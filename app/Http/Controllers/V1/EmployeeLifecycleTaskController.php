<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\EmployeeLifecycleTaskResource;
use App\Models\EmployeeLifecycleTask;
use App\Models\User;
use App\Services\Hr\HrAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class EmployeeLifecycleTaskController extends Controller
{
    public function index(User $user): AnonymousResourceCollection
    {
        abort_unless($user->role === 'employee', 404);

        return EmployeeLifecycleTaskResource::collection($user->lifecycleTasks()
            ->with('completedBy:uuid,name,last_name')
            ->orderBy('phase')
            ->orderBy('created_at')
            ->get());
    }

    public function store(Request $request, User $user, HrAuditLogger $audit): JsonResponse
    {
        abort_unless($user->role === 'employee', 404);
        $request->merge(['title' => trim((string) $request->input('title', ''))]);
        $data = $request->validate([
            'phase' => ['required', Rule::in(['onboarding', 'offboarding'])],
            'title' => ['required', 'string', 'max:255'],
        ]);
        $task = $user->lifecycleTasks()->create($data + ['created_by' => $request->user()->uuid]);
        $audit->record($request->user(), 'lifecycle_task_created', 'employee_lifecycle_task', $task->uuid, $user, null, ['phase' => $task->phase, 'title' => $task->title]);

        return EmployeeLifecycleTaskResource::make($task)->response()->setStatusCode(201);
    }

    public function update(Request $request, EmployeeLifecycleTask $task, HrAuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['completed' => ['required', 'boolean']]);
        $before = ['phase' => $task->phase, 'title' => $task->title, 'completed' => $task->completed_at !== null];
        $task->forceFill([
            'completed_at' => $data['completed'] ? now() : null,
            'completed_by' => $data['completed'] ? $request->user()->uuid : null,
        ])->save();
        $audit->record($request->user(), 'lifecycle_task_updated', 'employee_lifecycle_task', $task->uuid, $task->employee, $before, [...$before, 'completed' => $data['completed']]);

        return EmployeeLifecycleTaskResource::make($task->load('completedBy:uuid,name,last_name'))->response();
    }

    public function destroy(Request $request, EmployeeLifecycleTask $task, HrAuditLogger $audit): JsonResponse
    {
        $audit->record($request->user(), 'lifecycle_task_deleted', 'employee_lifecycle_task', $task->uuid, $task->employee, ['phase' => $task->phase, 'title' => $task->title]);
        $task->delete();

        return response()->json(status: 204);
    }
}
