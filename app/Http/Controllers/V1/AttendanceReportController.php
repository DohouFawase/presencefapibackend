<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Models\AbsenceAlert;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Models\WorkSite;
use App\Services\Reports\ExcelExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AttendanceReportController extends Controller
{
    public function export(Request $request, ExcelExportService $excel): JsonResponse|BinaryFileResponse
    {
        $response = $this->__invoke($request);
        if ($response->getStatusCode() >= 400) {
            return $response;
        }

        $report = $response->getData(true)['data'];
        $rows = collect($report['employees'])->map(fn (array $employee): array => [
            $employee['employee_name'],
            implode(', ', $employee['sites']),
            $employee['attendance_count'],
            round($employee['worked_minutes'] / 60, 2),
            $employee['late_arrivals'],
            $employee['late_minutes'],
            $employee['absence_alerts'],
            $employee['paid_leave_requests'],
            $employee['sick_leave_requests'],
            $employee['unpaid_leave_requests'],
            $employee['unjustified_absence_requests'],
        ]);

        return $excel->download(
            "rapport-presences-{$report['period']['from']}-{$report['period']['to']}.xlsx",
            'Présences',
            ['Employé', 'Sites', 'Pointages', 'Heures travaillées', 'Retards', 'Minutes de retard', 'Absences', 'Congés payés', 'Congés maladie', 'Congés sans solde', 'Absences injustifiées'],
            $rows,
        );
    }

    public function filters(): JsonResponse
    {
        return response()->json([
            'data' => [
                'employees' => User::query()
                    ->where('role', 'employee')
                    ->orderBy('name')
                    ->get(['uuid', 'name', 'last_name', 'email', 'is_active']),
                'work_sites' => WorkSite::query()
                    ->orderBy('name')
                    ->get(['uuid', 'name', 'is_active']),
                'departments' => Department::query()->where('is_active', true)->orderBy('name')->get(['uuid', 'name']),
            ],
        ]);
    }

    public function __invoke(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'user_id' => ['sometimes', 'uuid', 'exists:users,uuid'],
            'work_site_id' => ['sometimes', 'uuid', 'exists:work_sites,uuid'],
            'department_id' => ['sometimes', 'uuid', 'exists:departments,uuid'],
        ]);

        if (Carbon::parse($filters['from'])->diffInDays(Carbon::parse($filters['to'])) > 365) {
            return response()->json([
                'message' => 'La période du rapport ne peut pas dépasser 366 jours.',
            ], 422);
        }

        $rows = [];
        $rowFor = static function (User $user) use (&$rows): object {
            if (! isset($rows[$user->uuid])) {
                $rows[$user->uuid] = (object) [
                    'employee_uuid' => $user->uuid,
                    'employee_name' => trim($user->name.' '.$user->last_name),
                    'site_names' => [],
                    'attendance_count' => 0,
                    'worked_minutes' => 0,
                    'late_arrivals' => 0,
                    'late_minutes' => 0,
                    'absence_alerts' => 0,
                    'paid_leave_requests' => 0,
                    'sick_leave_requests' => 0,
                    'unpaid_leave_requests' => 0,
                    'unjustified_absence_requests' => 0,
                ];
            }

            return $rows[$user->uuid];
        };

        $attendances = Attendance::query()
            ->with([
                'user:uuid,name,last_name',
                'workSite:uuid,name,timezone',
                'workSchedule:uuid,start_time,grace_period_minutes',
            ])
            ->whereBetween('attendance_date', [$filters['from'], $filters['to']])
            ->whereHas('user', fn ($query) => $query->where('role', 'employee'))
            ->when(isset($filters['department_id']), fn ($query) => $query->whereHas('user', fn ($userQuery) => $userQuery->where('department_id', $filters['department_id'])))
            ->when(isset($filters['user_id']), fn ($query) => $query->where('user_id', $filters['user_id']))
            ->when(isset($filters['work_site_id']), fn ($query) => $query->where('work_site_id', $filters['work_site_id']))
            ->get();

        foreach ($attendances as $attendance) {
            $row = $rowFor($attendance->user);
            $workSite = $attendance->workSite;
            $workSchedule = $attendance->workSchedule;
            $row->site_names[$workSite->uuid] = $workSite->name;
            $row->attendance_count++;

            if ($attendance->checked_out_at) {
                $durationSeconds = $attendance->checked_out_at->getTimestamp()
                    - $attendance->checked_in_at->getTimestamp();
                $row->worked_minutes += max(0, intdiv($durationSeconds, 60));
            }

            $timezone = $workSite->timezone;
            $localCheckIn = $attendance->checked_in_at->copy()->timezone($timezone);
            $scheduledStart = Carbon::parse(
                $attendance->attendance_date->toDateString().' '.$workSchedule->start_time,
                $timezone,
            );
            $graceEndsAt = $scheduledStart->copy()
                ->addMinutes($workSchedule->grace_period_minutes);

            if ($localCheckIn->greaterThan($graceEndsAt)) {
                $row->late_arrivals++;
                $row->late_minutes += max(
                    0,
                    (int) $scheduledStart->diffInMinutes($localCheckIn),
                );
            }
        }

        $approvedLeaves = LeaveRequest::query()
            ->with('user:uuid,name,last_name')
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $filters['to'])
            ->whereDate('end_date', '>=', $filters['from'])
            ->when(isset($filters['user_id']), fn ($query) => $query->where('user_id', $filters['user_id']))
            ->when(isset($filters['department_id']), fn ($query) => $query->whereHas('user', fn ($userQuery) => $userQuery->where('department_id', $filters['department_id'])))
            ->when(
                isset($filters['work_site_id']),
                fn ($query) => $query->whereHas(
                    'user.workSchedules',
                    fn ($scheduleQuery) => $scheduleQuery->where('work_site_id', $filters['work_site_id']),
                ),
            )
            ->get();

        foreach ($approvedLeaves as $leave) {
            $row = $rowFor($leave->user);
            match ($leave->type) {
                'paid_leave' => $row->paid_leave_requests++,
                'sick_leave' => $row->sick_leave_requests++,
                'unpaid_leave' => $row->unpaid_leave_requests++,
                'unjustified_absence' => $row->unjustified_absence_requests++,
                default => null,
            };
        }

        $absenceAlerts = AbsenceAlert::query()
            ->with([
                'user:uuid,name,last_name',
                'workSchedule.workSite:uuid,name',
            ])
            ->whereBetween('attendance_date', [$filters['from'], $filters['to']])
            ->whereHas('user', fn ($query) => $query->where('role', 'employee'))
            ->when(isset($filters['department_id']), fn ($query) => $query->whereHas('user', fn ($userQuery) => $userQuery->where('department_id', $filters['department_id'])))
            ->when(isset($filters['user_id']), fn ($query) => $query->where('user_id', $filters['user_id']))
            ->when(
                isset($filters['work_site_id']),
                fn ($query) => $query->whereHas(
                    'workSchedule',
                    fn ($scheduleQuery) => $scheduleQuery->where('work_site_id', $filters['work_site_id']),
                ),
            )
            ->get();

        foreach ($absenceAlerts as $alert) {
            $coveredByApprovedLeave = $approvedLeaves->contains(
                fn (LeaveRequest $leave) => $leave->user_id === $alert->user_id
                    && $leave->start_date->lte($alert->attendance_date)
                    && $leave->end_date->gte($alert->attendance_date),
            );

            if ($coveredByApprovedLeave) {
                continue;
            }

            $row = $rowFor($alert->user);
            $row->site_names[$alert->workSchedule->workSite->uuid] =
                $alert->workSchedule->workSite->name;
            $row->absence_alerts++;
        }

        $employees = collect($rows)
            ->map(fn (object $row): array => [
                'employee_uuid' => $row->employee_uuid,
                'employee_name' => $row->employee_name,
                'sites' => array_values($row->site_names),
                'attendance_count' => $row->attendance_count,
                'worked_minutes' => $row->worked_minutes,
                'late_arrivals' => $row->late_arrivals,
                'late_minutes' => $row->late_minutes,
                'absence_alerts' => $row->absence_alerts,
                'paid_leave_requests' => $row->paid_leave_requests,
                'sick_leave_requests' => $row->sick_leave_requests,
                'unpaid_leave_requests' => $row->unpaid_leave_requests,
                'unjustified_absence_requests' => $row->unjustified_absence_requests,
            ])
            ->sortBy('employee_name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return response()->json([
            'data' => [
                'period' => [
                    'from' => $filters['from'],
                    'to' => $filters['to'],
                ],
                'summary' => [
                    'employees_count' => $employees->count(),
                    'attendance_count' => $employees->sum('attendance_count'),
                    'worked_minutes' => $employees->sum('worked_minutes'),
                    'late_arrivals' => $employees->sum('late_arrivals'),
                    'late_minutes' => $employees->sum('late_minutes'),
                    'absence_alerts' => $employees->sum('absence_alerts'),
                    'approved_leave_requests' => $employees->sum('paid_leave_requests')
                        + $employees->sum('sick_leave_requests')
                        + $employees->sum('unpaid_leave_requests')
                        + $employees->sum('unjustified_absence_requests'),
                ],
                'employees' => $employees,
            ],
        ]);
    }
}
