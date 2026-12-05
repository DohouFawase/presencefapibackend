<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\WorkScheduleTemplateResource;
use App\Models\Department;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Models\WorkScheduleTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WorkScheduleTemplateController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        return WorkScheduleTemplateResource::collection(WorkScheduleTemplate::query()
            ->with('workSite:uuid,name')
            ->when(filled($filters['search'] ?? null), fn ($query) => $query->where('name', 'like', '%'.$filters['search'].'%'))
            ->when(isset($filters['status']), fn ($query) => $query->where('is_active', $filters['status'] === 'active'))
            ->orderBy('name')
            ->paginate(20));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules());
        $data['weekdays'] = array_map('intval', $data['weekdays']);
        $template = WorkScheduleTemplate::create($data);

        return WorkScheduleTemplateResource::make($template->load('workSite:uuid,name'))
            ->response()->setStatusCode(201);
    }

    public function show(WorkScheduleTemplate $scheduleTemplate): WorkScheduleTemplateResource
    {
        return WorkScheduleTemplateResource::make($scheduleTemplate->load('workSite:uuid,name'));
    }

    public function update(Request $request, WorkScheduleTemplate $scheduleTemplate): WorkScheduleTemplateResource
    {
        $data = $request->validate($this->rules(true, $scheduleTemplate));
        if (isset($data['weekdays'])) {
            $data['weekdays'] = array_map('intval', $data['weekdays']);
        }
        $scheduleTemplate->update($data);

        return WorkScheduleTemplateResource::make($scheduleTemplate->refresh()->load('workSite:uuid,name'));
    }

    public function destroy(WorkScheduleTemplate $scheduleTemplate): JsonResponse
    {
        $scheduleTemplate->delete();

        return response()->json(status: 204);
    }

    public function apply(Request $request, WorkScheduleTemplate $scheduleTemplate): JsonResponse
    {
        abort_unless($scheduleTemplate->is_active, 409, 'Ce modèle d’horaire est inactif.');
        $data = $request->validate([
            'employee_id' => ['required_without:department_id', 'nullable', 'uuid', 'exists:users,uuid'],
            'department_id' => ['required_without:employee_id', 'nullable', 'uuid', 'exists:departments,uuid'],
        ]);

        if (! empty($data['employee_id']) && ! empty($data['department_id'])) {
            return response()->json(['message' => 'Choisissez un employé ou un département, pas les deux.'], 422);
        }

        $employees = User::query()->where('role', 'employee')->where('is_active', true);
        if (! empty($data['employee_id'])) {
            $employees->where('uuid', $data['employee_id']);
        } else {
            $department = Department::query()->whereKey($data['department_id'])->where('is_active', true)->firstOrFail();
            $employees->where('department_id', $department->uuid);
        }
        $users = $employees->get();
        if ($users->isEmpty()) {
            return response()->json(['message' => 'Aucun employé actif ne correspond à cette affectation.'], 422);
        }

        DB::transaction(function () use ($users, $scheduleTemplate): void {
            foreach ($users as $user) {
                foreach (range(1, 5) as $weekday) {
                    if (! in_array($weekday, $scheduleTemplate->weekdays, true)) {
                        WorkSchedule::query()->where('user_id', $user->uuid)->where('weekday', $weekday)->update(['is_active' => false]);

                        continue;
                    }

                    $schedule = WorkSchedule::query()
                        ->where('user_id', $user->uuid)
                        ->where('work_site_id', $scheduleTemplate->work_site_id)
                        ->where('weekday', $weekday)
                        ->whereDoesntHave('attendances')
                        ->first() ?? new WorkSchedule([
                            'user_id' => $user->uuid,
                            'work_site_id' => $scheduleTemplate->work_site_id,
                            'weekday' => $weekday,
                        ]);
                    $schedule->fill([
                        'start_time' => $scheduleTemplate->start_time,
                        'end_time' => $scheduleTemplate->end_time,
                        'grace_period_minutes' => $scheduleTemplate->grace_period_minutes,
                        'is_active' => true,
                    ])->save();

                    WorkSchedule::query()->where('user_id', $user->uuid)->where('weekday', $weekday)
                        ->where('uuid', '!=', $schedule->uuid)->update(['is_active' => false]);
                }
            }
        });

        return response()->json(['message' => 'Le modèle a été appliqué à '.$users->count().' employé(s).']);
    }

    private function rules(bool $partial = false, ?WorkScheduleTemplate $template = null): array
    {
        $required = $partial ? 'sometimes' : 'required';
        $nameRules = [$required, 'string', 'max:255'];
        $nameRules[] = $template
            ? Rule::unique('work_schedule_templates', 'name')->ignore($template->uuid, 'uuid')
            : 'unique:work_schedule_templates,name';

        return [
            'name' => $nameRules,
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'work_site_id' => [$required, 'uuid', 'exists:work_sites,uuid,is_active,1'],
            'weekdays' => [$required, 'array', 'min:1', 'max:5'],
            'weekdays.*' => ['required', 'integer', 'between:1,5', 'distinct'],
            'start_time' => [$required, 'date_format:H:i'],
            'end_time' => [$required, 'date_format:H:i', 'after:start_time'],
            'grace_period_minutes' => [$required, 'integer', 'between:0,180'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
