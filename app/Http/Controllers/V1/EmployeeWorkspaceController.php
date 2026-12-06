<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Models\AssignedTask;
use App\Models\EmployeeMessage;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmployeeWorkspaceController extends Controller
{
    public function mySkills(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()->skills ?? []]);
    }

    public function updateMySkills(Request $request): JsonResponse
    {
        $data = $request->validate([
            'skills' => ['required', 'array', 'max:30'],
            'skills.*' => ['required', 'string', 'min:1', 'max:60'],
        ]);
        $skills = collect($data['skills'])->map(fn ($skill) => trim($skill))
            ->filter()->unique(fn ($skill) => mb_strtolower($skill))->values()->all();
        $request->user()->update(['skills' => $skills]);

        return response()->json(['data' => $skills]);
    }

    public function missionSuggestions(Request $request): JsonResponse
    {
        $data = $request->validate([
            'skills' => ['sometimes', 'array', 'max:20'],
            'skills.*' => ['required', 'string', 'max:60'],
            'date' => ['sometimes', 'date'],
        ]);
        $requiredSkills = collect($data['skills'] ?? [])->map(fn ($skill) => mb_strtolower(trim($skill)))->filter()->unique()->values();
        $missionDate = $data['date'] ?? today()->toDateString();
        $employees = User::query()->where('role', 'employee')->where('is_active', true)
            ->withCount(['assignedTasks as open_missions_count' => fn ($query) => $query->whereNull('completed_at')])
            ->withExists(['leaveRequests as on_leave' => fn ($query) => $query->where('status', 'approved')->whereDate('start_date', '<=', $missionDate)->whereDate('end_date', '>=', $missionDate)])
            ->get(['uuid', 'name', 'last_name', 'job_title', 'skills']);

        $suggestions = $employees->map(function (User $employee) use ($requiredSkills): array {
            $skills = collect($employee->skills ?? []);
            $normalized = $skills->map(fn ($skill) => mb_strtolower(trim($skill)));
            $matches = $requiredSkills->intersect($normalized)->values();
            $score = $requiredSkills->isEmpty() ? 0 : (int) round($matches->count() / $requiredSkills->count() * 100);

            return [
                'uuid' => $employee->uuid,
                'name' => $employee->name,
                'last_name' => $employee->last_name,
                'job_title' => $employee->job_title,
                'skills' => $skills->values(),
                'matching_skills' => $skills->filter(fn ($skill) => $matches->contains(mb_strtolower(trim($skill))))->values(),
                'match_score' => $score,
                'open_missions_count' => (int) $employee->open_missions_count,
                'on_leave' => (bool) $employee->on_leave,
            ];
        })->sort(fn ($a, $b) => ($a['on_leave'] <=> $b['on_leave']) ?: (($b['match_score'] <=> $a['match_score']) ?: ($a['open_missions_count'] <=> $b['open_missions_count'])))->values();

        return response()->json(['data' => $suggestions]);
    }

    public function adminTasks(Request $request)
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'employee_id' => ['sometimes', 'uuid', 'exists:users,uuid'],
            'status' => ['sometimes', 'in:in_progress,completed'],
        ]);

        $tasks = AssignedTask::query()->with('employee:uuid,name,last_name,email')
            ->when(isset($filters['employee_id']), fn ($query) => $query->where('employee_id', $filters['employee_id']))
            ->when(isset($filters['status']), fn ($query) => $filters['status'] === 'completed'
                ? $query->whereNotNull('completed_at')
                : $query->whereNull('completed_at'))
            ->when(filled($filters['search'] ?? null), fn ($query) => $query->where(fn ($searchQuery) => $searchQuery
                ->where('title', 'like', '%'.$filters['search'].'%')
                ->orWhere('description', 'like', '%'.$filters['search'].'%')
                ->orWhereHas('employee', fn ($employeeQuery) => $employeeQuery
                    ->where('name', 'like', '%'.$filters['search'].'%')
                    ->orWhere('last_name', 'like', '%'.$filters['search'].'%'))))
            ->latest()->paginate(30);

        return response()->json([
            'data' => $tasks->items(),
            'links' => [
                'first' => $tasks->url(1),
                'last' => $tasks->url($tasks->lastPage()),
                'prev' => $tasks->previousPageUrl(),
                'next' => $tasks->nextPageUrl(),
            ],
            'meta' => [
                'current_page' => $tasks->currentPage(),
                'last_page' => $tasks->lastPage(),
                'per_page' => $tasks->perPage(),
                'total' => $tasks->total(),
            ],
        ]);
    }

    public function assignTask(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'uuid', 'exists:users,uuid'],
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'due_date' => ['nullable', 'date', 'after_or_equal:today'],
        ]);
        $employee = User::query()->whereKey($data['employee_id'])->where('role', 'employee')->where('is_active', true)->firstOrFail();
        $task = $employee->assignedTasks()->create([...$data, 'assigned_by' => $request->user()->uuid]);

        return response()->json(['data' => $task->load('employee:uuid,name,last_name')], 201);
    }

    public function sendMessage(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'uuid', 'exists:users,uuid'],
            'subject' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:10000'],
        ]);
        $employee = User::query()->whereKey($data['employee_id'])->where('role', 'employee')->where('is_active', true)->firstOrFail();
        $message = $employee->employeeMessages()->create([
            'sent_by' => $request->user()->uuid,
            'subject' => $data['subject'],
            'body' => $data['body'],
        ]);

        return response()->json(['data' => $message], 201);
    }

    public function myTasks(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()->assignedTasks()->with('assigner:uuid,name,last_name')->latest()->get()]);
    }

    public function updateTask(Request $request, AssignedTask $assignedTask): JsonResponse
    {
        abort_unless($assignedTask->employee_id === $request->user()->uuid, 404);
        $data = $request->validate(['completed' => ['required', 'boolean']]);
        $assignedTask->update(['completed_at' => $data['completed'] ? now() : null]);

        return response()->json(['data' => $assignedTask->refresh()]);
    }

    public function myMessages(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()->employeeMessages()->with('sender:uuid,name,last_name')->latest()->get()]);
    }

    public function readMessage(Request $request, EmployeeMessage $employeeMessage): JsonResponse
    {
        abort_unless($employeeMessage->employee_id === $request->user()->uuid, 404);
        $employeeMessage->update(['read_at' => $employeeMessage->read_at ?? now()]);

        return response()->json(['data' => $employeeMessage->refresh()]);
    }
}
