<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\DailyTask\StoreDailyTaskRequest;
use App\Http\Requests\DailyTask\UpdateDailyTaskRequest;
use App\Http\Resources\V1\DailyTaskResource;
use App\Models\DailyTask;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class DailyTaskController extends Controller
{
    public function range(Request $request): AnonymousResourceCollection
    {
        $range = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        if (Carbon::parse($range['from'])->diffInDays(Carbon::parse($range['to'])) > 31) {
            throw ValidationException::withMessages(['to' => ['La période de l’agenda ne peut pas dépasser 31 jours.']]);
        }

        return DailyTaskResource::collection(DailyTask::query()
            ->where('user_id', $request->user()->uuid)
            ->whereBetween('task_date', [$range['from'], $range['to']])
            ->orderBy('task_date')
            ->orderBy('completed_at')
            ->latest('created_at')
            ->get());
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        return DailyTaskResource::collection(
            DailyTask::query()
                ->where('user_id', $request->user()->uuid)
                ->whereDate('task_date', $filters['date'])
                ->orderBy('completed_at')
                ->latest('created_at')
                ->get(),
        );
    }

    public function store(StoreDailyTaskRequest $request): JsonResponse
    {
        $dailyTask = $request->user()->dailyTasks()->create($request->validated());

        return DailyTaskResource::make($dailyTask)
            ->response()
            ->setStatusCode(201);
    }

    public function update(
        UpdateDailyTaskRequest $request,
        DailyTask $dailyTask,
    ): JsonResponse {
        abort_unless($dailyTask->user_id === $request->user()->uuid, 404);

        $dailyTask->update([
            'completed_at' => $request->validated('completed') ? now() : null,
        ]);

        return DailyTaskResource::make($dailyTask->refresh())->response();
    }

    public function destroy(Request $request, DailyTask $dailyTask): JsonResponse
    {
        abort_unless($dailyTask->user_id === $request->user()->uuid, 404);

        $dailyTask->delete();

        return response()->json(['message' => 'La tâche a été supprimée.']);
    }
}
