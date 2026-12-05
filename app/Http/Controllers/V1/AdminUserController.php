<?php

namespace App\Http\Controllers\V1;

use App\Exceptions\Attendance\BadgeEmailDeliveryException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreEmployeeRequest;
use App\Http\Requests\Admin\UpdateEmployeeRequest;
use App\Http\Resources\V1\UserResource;
use App\Models\Department;
use App\Models\User;
use App\Models\WorkSite;
use App\Repositories\Contracts\Attendance\AttendanceBadgeRepositoryInterface;
use App\Repositories\Contracts\User\UserRepositoryInterface;
use App\Repositories\Contracts\WorkSchedule\WorkScheduleRepositoryInterface;
use App\Services\Attendance\AttendanceBadgeEmailService;
use App\Services\Hr\HrAuditLogger;
use App\Services\Hr\EmployeeLifecycleDefaults;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class AdminUserController extends Controller
{
    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly WorkScheduleRepositoryInterface $workSchedules,
        private readonly AttendanceBadgeRepositoryInterface $badges,
        private readonly AttendanceBadgeEmailService $badgeEmail,
    ) {}

    public function setRole(Request $request, User $user, HrAuditLogger $audit): JsonResponse
    {
        if ($user->role === 'admin') {
            return response()->json(['message' => 'Le rôle d’un administrateur ne peut pas être modifié ici.'], 422);
        }

        $data = $request->validate([
            'role' => ['required', Rule::in(['employee', 'hr'])],
            'department_id' => ['required', 'uuid', 'exists:departments,uuid,is_active,1'],
        ]);

        if ($data['role'] === 'hr') {
            $departmentName = Str::lower(Str::ascii(Department::query()->whereKey($data['department_id'])->value('name') ?? ''));
            abort_unless(
                $departmentName === 'rh'
                    || str_starts_with($departmentName, 'ressources humaines')
                    || str_starts_with($departmentName, 'human resources'),
                422,
                'Affectez d’abord cette personne au département Ressources humaines.',
            );
        }

        $before = ['role' => $user->role, 'department_id' => $user->department_id];
        $user->forceFill([
            'role' => $data['role'],
            'department_id' => $data['department_id'],
        ])->save();
        $audit->record($request->user(), 'employee_role_updated', 'employee', $user->uuid, $user, $before, ['role' => $user->role, 'department_id' => $user->department_id]);

        return UserResource::make($user->refresh()->load('department:uuid,name'))->response();
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'in:active,inactive'],
            'department_id' => ['sometimes', 'uuid', 'exists:departments,uuid'],
        ]);

        return UserResource::collection($this->users->paginateEmployees($filters));
    }

    public function hrUsers(): AnonymousResourceCollection
    {
        return UserResource::collection(User::query()
            ->with('department:uuid,name')
            ->where('role', 'hr')
            ->orderBy('name')
            ->orderBy('last_name')
            ->paginate(20));
    }

    public function show(User $user): JsonResponse
    {
        if ($user->role !== 'employee') {
            return response()->json(['message' => 'Seuls les employés peuvent être consultés ici.'], 404);
        }

        return UserResource::make($user->load('department:uuid,name'))->response();
    }

    public function store(StoreEmployeeRequest $request, HrAuditLogger $audit, EmployeeLifecycleDefaults $lifecycleDefaults): JsonResponse
    {
        if (! $this->badgeEmail->isConfigured()) {
            return response()->json([
                'message' => 'Configurez un serveur SMTP avant de créer un employé et d’envoyer sa carte.',
            ], 503);
        }

        $employeeData = $request->validated();
        $workSiteId = $employeeData['work_site_id'] ?? null;
        $weekdays = array_map('intval', $employeeData['workdays'] ?? range(1, 5));
        unset($employeeData['work_site_id']);
        unset($employeeData['workdays']);
        $photo = $request->file('photo');
        unset($employeeData['photo']);

        if (! $workSiteId) {
            $activeSiteIds = WorkSite::query()
                ->where('is_active', true)
                ->limit(2)
                ->pluck('uuid');
            $workSiteId = $activeSiteIds->count() === 1 ? $activeSiteIds->first() : null;
        }

        $siteName = $workSiteId
            ? WorkSite::query()->whereKey($workSiteId)->value('name')
            : null;
        $employeePart = Str::slug($employeeData['name'].'-'.$employeeData['last_name']) ?: 'employee';
        $sitePart = Str::slug($siteName ?? 'site') ?: 'site';
        $initialPassword = substr($employeePart, 0, 20)
            .'-'.substr($sitePart, 0, 16)
            .'-'.Str::random(16);
        $employeeData['password'] = $initialPassword;

        $photoPath = null;

        try {
            [$user, $badgeToken] = DB::transaction(function () use ($employeeData, $initialPassword, $workSiteId, $weekdays, $photo, &$photoPath, $request, $lifecycleDefaults): array {
                if ($photo) {
                    $photoPath = $photo->store(
                        'employee-photos',
                        config('filesystems.employee_photos_disk', 'local'),
                    );

                    if (! is_string($photoPath)) {
                        throw new \RuntimeException('La photo de l’employé n’a pas pu être enregistrée.');
                    }

                    $employeeData['photo_path'] = $photoPath;
                }

                $user = $this->users->createEmployee($employeeData);
                if ($workSiteId) {
                    $this->workSchedules->assignWeekdays($user->uuid, $workSiteId, $weekdays);
                }
                $lifecycleDefaults->createFor($user->uuid, $request->user()->uuid);
                $badgeToken = $this->badges->issueFor($user);
                $this->badgeEmail->send($user, $badgeToken, $initialPassword);

                return [$user, $badgeToken];
            });
        } catch (Throwable $exception) {
            if ($photoPath) {
                Storage::disk(config('filesystems.employee_photos_disk', 'local'))->delete($photoPath);
            }

            if (! ($exception instanceof BadgeEmailDeliveryException)) {
                throw $exception;
            }

            Log::error('Employee creation email could not be sent.', [
                'exception' => $exception,
            ]);

            return response()->json([
                'message' => 'Le compte et sa carte n’ont pas pu être créés. Vérifiez la configuration e-mail, puis réessayez.',
            ], 503);
        }

        $audit->record($request->user(), 'employee_created', 'employee', $user->uuid, $user, null, [
            'name' => $user->name,
            'last_name' => $user->last_name,
            'job_title' => $user->job_title,
            'hired_at' => $user->hired_at?->toDateString(),
            'department_id' => $user->department_id,
        ]);

        return UserResource::make($user)
            ->additional([
                'message' => 'Le compte, la carte QR et le mot de passe initial ont été envoyés par e-mail.',
                'badge_qr_payload' => $badgeToken,
            ])
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateEmployeeRequest $request, User $user, HrAuditLogger $audit): JsonResponse
    {
        if ($user->role !== 'employee') {
            return response()->json(['message' => 'Seuls les employés peuvent être modifiés ici.'], 404);
        }

        $changes = $request->validated();
        $before = collect($changes)->keys()->filter(fn (string $key) => in_array($key, ['name', 'last_name', 'job_title', 'hired_at', 'email', 'phone', 'address', 'birth_date', 'department_id'], true))
            ->mapWithKeys(fn (string $key) => [$key => $user->getAttribute($key) instanceof \DateTimeInterface ? $user->getAttribute($key)->format('Y-m-d') : $user->getAttribute($key)])
            ->all();
        if (isset($changes['department_id'])
            && $changes['department_id'] !== $user->department_id
            && ! Department::query()->whereKey($changes['department_id'])->where('is_active', true)->exists()) {
            return response()->json([
                'message' => 'Un nouvel employé ne peut être rattaché qu’à un département actif.',
                'errors' => ['department_id' => ['Sélectionnez un département actif.']],
            ], 422);
        }
        $photo = $request->file('photo');
        unset($changes['photo']);
        $oldPhotoPath = $user->photo_path;
        $newPhotoPath = $photo?->store(
            'employee-photos',
            config('filesystems.employee_photos_disk', 'local'),
        );

        if ($photo && ! is_string($newPhotoPath)) {
            return response()->json([
                'message' => 'La photo de l’employé n’a pas pu être enregistrée.',
            ], 503);
        }

        if ($newPhotoPath) {
            $changes['photo_path'] = $newPhotoPath;
        }

        try {
            $user = $this->users->updateEmployee($user, $changes);
            $after = collect(array_keys($before))->mapWithKeys(fn (string $key) => [$key => $user->getAttribute($key) instanceof \DateTimeInterface ? $user->getAttribute($key)->format('Y-m-d') : $user->getAttribute($key)])->all();
            if ($before !== $after) {
                $audit->record($request->user(), 'employee_profile_updated', 'employee', $user->uuid, $user, $before, $after);
            }
        } catch (Throwable $exception) {
            if ($newPhotoPath) {
                Storage::disk(config('filesystems.employee_photos_disk', 'local'))->delete($newPhotoPath);
            }

            throw $exception;
        }

        if ($newPhotoPath && $oldPhotoPath) {
            Storage::disk(config('filesystems.employee_photos_disk', 'local'))->delete($oldPhotoPath);
        }

        return UserResource::make($user)->response();
    }

    public function destroy(Request $request, User $user, HrAuditLogger $audit): JsonResponse
    {
        if ($user->role !== 'employee') {
            return response()->json(['message' => 'Seuls les employés peuvent être désactivés ici.'], 404);
        }

        if (! $this->users->deactivateEmployee($user)) {
            return response()->json([
                'message' => 'Clôturez le pointage en cours avant de désactiver cet employé.',
            ], 409);
        }

        $audit->record($request->user(), 'employee_deactivated', 'employee', $user->uuid, $user, ['is_active' => true], ['is_active' => false]);

        return response()->json(['message' => 'Employé désactivé; son historique est conservé.']);
    }

    public function activate(Request $request, User $user, HrAuditLogger $audit): JsonResponse
    {
        if ($user->role !== 'employee') {
            return response()->json(['message' => 'Seuls les employés peuvent être réactivés ici.'], 404);
        }

        $wasActive = $user->is_active;
        $employee = $this->users->activateEmployee($user);
        if (! $wasActive) {
            $audit->record($request->user(), 'employee_activated', 'employee', $employee->uuid, $employee, ['is_active' => false], ['is_active' => true]);
        }

        return UserResource::make($employee)->response();
    }
}
