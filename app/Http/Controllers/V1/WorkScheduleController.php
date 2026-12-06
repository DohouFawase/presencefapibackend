<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\WorkScheduleResource;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Repositories\Contracts\WorkSchedule\WorkScheduleRepositoryInterface;
use App\Services\Hr\HrAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class WorkScheduleController extends Controller
{
    private const START_TIME = '08:30';

    private const END_TIME = '18:00';

    private const GRACE_PERIOD_MINUTES = 15;

    public function __construct(private readonly WorkScheduleRepositoryInterface $workSchedules) {}

    public function index(): AnonymousResourceCollection
    {
        return WorkScheduleResource::collection($this->workSchedules->paginate());
    }

    public function plans(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'work_site_id' => ['sometimes', 'nullable', 'uuid', 'exists:work_sites,uuid'],
            'weekday' => ['sometimes', 'nullable', 'integer', 'between:1,5'],
        ]);

        $employees = User::query()
            ->where('role', 'employee')
            ->where('is_active', true)
            ->with(['workSchedules.workSite:uuid,name'])
            ->when(
                filled($filters['search'] ?? null),
                fn ($query) => $query->where(fn ($employeeQuery) => $employeeQuery
                    ->where('name', 'like', '%'.$filters['search'].'%')
                    ->orWhere('last_name', 'like', '%'.$filters['search'].'%')
                    ->orWhere('email', 'like', '%'.$filters['search'].'%')),
            )
            ->when(
                filled($filters['work_site_id'] ?? null),
                fn ($query) => $query->whereHas('workSchedules', fn ($scheduleQuery) => $scheduleQuery
                    ->where('is_active', true)
                    ->where('work_site_id', $filters['work_site_id'])),
            )
            ->when(
                filled($filters['weekday'] ?? null),
                fn ($query) => $query->whereHas('workSchedules', fn ($scheduleQuery) => $scheduleQuery
                    ->where('is_active', true)
                    ->where('weekday', $filters['weekday'])),
            )
            ->orderBy('name')
            ->orderBy('last_name')
            ->paginate(20);

        return response()->json([
            'data' => $employees->getCollection()->map(fn (User $employee): array => [
                'uuid' => $employee->uuid,
                'name' => $employee->name,
                'last_name' => $employee->last_name,
                'work_schedules' => $employee->workSchedules
                    ->sortBy('weekday')
                    ->values()
                    ->map(fn (WorkSchedule $schedule): array => [
                        'uuid' => $schedule->uuid,
                        'user_id' => $schedule->user_id,
                        'work_site_id' => $schedule->work_site_id,
                        'weekday' => $schedule->weekday,
                        'start_time' => $schedule->start_time,
                        'end_time' => $schedule->end_time,
                        'grace_period_minutes' => $schedule->grace_period_minutes,
                        'is_active' => $schedule->is_active,
                        'work_site' => $schedule->workSite
                            ? ['uuid' => $schedule->workSite->uuid, 'name' => $schedule->workSite->name]
                            : null,
                    ]),
            ]),
            'links' => [
                'first' => $employees->url(1),
                'last' => $employees->url($employees->lastPage()),
                'prev' => $employees->previousPageUrl(),
                'next' => $employees->nextPageUrl(),
            ],
            'meta' => [
                'current_page' => $employees->currentPage(),
                'last_page' => $employees->lastPage(),
                'per_page' => $employees->perPage(),
                'total' => $employees->total(),
            ],
        ]);
    }

    public function updatePlan(Request $request, User $user, HrAuditLogger $audit): JsonResponse
    {
        abort_unless($user->role === 'employee' && $user->is_active, 404);

        $data = $request->validate([
            'work_site_id' => ['required', 'uuid', 'exists:work_sites,uuid,is_active,1'],
            'weekdays' => ['required', 'array', 'min:1'],
            'weekdays.*' => ['required', 'integer', 'between:1,5', 'distinct'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'grace_period_minutes' => ['required', 'integer', 'between:0,180'],
        ]);
        $selectedDays = array_map('intval', $data['weekdays']);
        $before = $user->workSchedules()->where('is_active', true)->orderBy('weekday')->get(['weekday', 'work_site_id', 'start_time', 'end_time', 'grace_period_minutes'])->toArray();

        DB::transaction(function () use ($user, $data, $selectedDays): void {
            foreach (range(1, 5) as $weekday) {
                if (! in_array($weekday, $selectedDays, true)) {
                    WorkSchedule::query()
                        ->where('user_id', $user->uuid)
                        ->where('weekday', $weekday)
                        ->update(['is_active' => false]);

                    continue;
                }

                $schedule = WorkSchedule::query()
                    ->where('user_id', $user->uuid)
                    ->where('weekday', $weekday)
                    ->where('work_site_id', $data['work_site_id'])
                    ->whereDoesntHave('attendances')
                    ->first();

                if ($schedule) {
                    $schedule->update([
                        'start_time' => $data['start_time'],
                        'end_time' => $data['end_time'],
                        'grace_period_minutes' => $data['grace_period_minutes'],
                        'is_active' => true,
                    ]);
                } else {
                    $schedule = WorkSchedule::query()->create([
                        'user_id' => $user->uuid,
                        'work_site_id' => $data['work_site_id'],
                        'weekday' => $weekday,
                        'start_time' => $data['start_time'],
                        'end_time' => $data['end_time'],
                        'grace_period_minutes' => $data['grace_period_minutes'],
                        'is_active' => true,
                    ]);
                }

                WorkSchedule::query()
                    ->where('user_id', $user->uuid)
                    ->where('weekday', $weekday)
                    ->where('uuid', '!=', $schedule->uuid)
                    ->update(['is_active' => false]);
            }
        });

        $after = $user->workSchedules()->where('is_active', true)->orderBy('weekday')->get(['weekday', 'work_site_id', 'start_time', 'end_time', 'grace_period_minutes'])->toArray();
        if ($before !== $after) {
            $audit->record($request->user(), 'work_schedule_plan_updated', 'work_schedule_plan', $user->uuid, $user, ['schedules' => $before], ['schedules' => $after]);
        }

        return response()->json([
            'message' => 'Les jours de travail ont été mis à jour.',
        ]);
    }

    public function mine(Request $request): AnonymousResourceCollection
    {
        return WorkScheduleResource::collection(
            $request->user()->workSchedules()
                ->where('is_active', true)
                ->with('workSite:uuid,name,address,timezone')
                ->orderBy('weekday')
                ->get(),
        );
    }

    public function store(Request $request, HrAuditLogger $audit)
    {
        $data = $request->validate($this->rules());
        $data['start_time'] = $data['start_time'] ?? self::START_TIME;
        $data['end_time'] = $data['end_time'] ?? self::END_TIME;
        $data['grace_period_minutes'] = $data['grace_period_minutes'] ?? self::GRACE_PERIOD_MINUTES;
        $schedule = $this->workSchedules->create($data);
        $audit->record($request->user(), 'work_schedule_created', 'work_schedule', $schedule->uuid, $schedule->user, null, $schedule->only(['weekday', 'work_site_id', 'start_time', 'end_time', 'grace_period_minutes']));

        return WorkScheduleResource::make($schedule)->response()->setStatusCode(201);
    }

    public function show(WorkSchedule $workSchedule)
    {
        return WorkScheduleResource::make($this->workSchedules->show($workSchedule))->response();
    }

    public function update(Request $request, WorkSchedule $workSchedule, HrAuditLogger $audit)
    {
        $data = $request->validate($this->rules(true));
        abort_if(
            ($data['weekday'] ?? $workSchedule->weekday) > 5,
            422,
            'Les horaires sont limités du lundi au vendredi.',
        );
        if ($workSchedule->attendances()->exists() && array_intersect(
            ['user_id', 'work_site_id', 'weekday', 'start_time', 'end_time', 'grace_period_minutes'],
            array_keys($data),
        )) {
            return response()->json([
                'message' => 'Cet horaire possède un historique de pointage. Créez un nouvel horaire pour conserver les anciens calculs.',
            ], 409);
        }
        $before = $workSchedule->only(array_keys($data));
        $workSchedule = $this->workSchedules->update($workSchedule, $data);
        $after = $workSchedule->only(array_keys($data));
        if ($before !== $after) {
            $audit->record($request->user(), 'work_schedule_updated', 'work_schedule', $workSchedule->uuid, $workSchedule->user, $before, $after);
        }

        return WorkScheduleResource::make($workSchedule)->response();
    }

    public function destroy(Request $request, WorkSchedule $workSchedule, HrAuditLogger $audit): JsonResponse
    {
        $before = $workSchedule->only(['weekday', 'work_site_id', 'start_time', 'end_time', 'grace_period_minutes']);
        if (! $this->workSchedules->delete($workSchedule)) {
            return response()->json([
                'message' => 'Cet horaire ne peut pas être supprimé car il possède des pointages.',
            ], 409);
        }

        $audit->record($request->user(), 'work_schedule_deleted', 'work_schedule', $workSchedule->uuid, $workSchedule->user, $before);

        return response()->json(status: 204);
    }

    private function rules(bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'user_id' => [$required, 'uuid', 'exists:users,uuid'],
            'work_site_id' => [$required, 'uuid', 'exists:work_sites,uuid'],
            'weekday' => [$required, 'integer', 'between:1,5'],
            'start_time' => [$partial ? 'sometimes' : 'nullable', 'date_format:H:i'],
            'end_time' => [$partial ? 'sometimes' : 'nullable', 'date_format:H:i', 'after:start_time'],
            'grace_period_minutes' => [$partial ? 'sometimes' : 'nullable', 'integer', 'between:0,180'],
            'is_active' => [$partial ? 'sometimes' : 'nullable', 'boolean'],
        ];
    }
}
