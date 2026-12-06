<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HrCalendarController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $range = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $leaveEvents = LeaveRequest::query()
            ->with('user:uuid,name,last_name,job_title')
            ->whereIn('status', ['pending', 'approved'])
            ->whereDate('start_date', '<=', $range['to'])
            ->whereDate('end_date', '>=', $range['from'])
            ->get()
            ->map(fn (LeaveRequest $leave): array => [
                'id' => 'leave:'.$leave->uuid,
                'kind' => 'leave',
                'title' => $this->leaveTitle($leave->type),
                'start_date' => $leave->start_date->toDateString(),
                'end_date' => $leave->end_date->toDateString(),
                'status' => $leave->status,
                'employee_id' => $leave->user_id,
                'employee_name' => $leave->user ? trim($leave->user->name.' '.$leave->user->last_name) : 'Employé supprimé',
                'job_title' => $leave->user?->job_title,
            ]);

        $hireEvents = User::query()
            ->where('role', 'employee')
            ->whereNotNull('hired_at')
            ->whereDate('hired_at', '>=', $range['from'])
            ->whereDate('hired_at', '<=', $range['to'])
            ->orderBy('hired_at')
            ->get(['uuid', 'name', 'last_name', 'job_title', 'hired_at'])
            ->map(fn (User $employee): array => [
                'id' => 'hire:'.$employee->uuid,
                'kind' => 'hire',
                'title' => 'Arrivée',
                'start_date' => $employee->hired_at->toDateString(),
                'end_date' => $employee->hired_at->toDateString(),
                'status' => null,
                'employee_id' => $employee->uuid,
                'employee_name' => trim($employee->name.' '.$employee->last_name),
                'job_title' => $employee->job_title,
            ]);

        return response()->json([
            'data' => $leaveEvents->concat($hireEvents)->sortBy('start_date')->values(),
        ]);
    }

    private function leaveTitle(string $type): string
    {
        return match ($type) {
            'paid_leave' => 'Congé payé',
            'sick_leave' => 'Congé maladie',
            'unpaid_leave' => 'Congé sans solde',
            'unjustified_absence' => 'Absence non justifiée',
            default => 'Congé',
        };
    }
}
