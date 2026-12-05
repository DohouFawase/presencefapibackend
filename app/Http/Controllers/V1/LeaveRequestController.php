<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Leave\ReviewLeaveRequest as ReviewLeaveRequestInput;
use App\Http\Requests\Leave\StoreLeaveRequest as StoreLeaveRequestInput;
use App\Http\Resources\V1\LeaveRequestResource;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Notifications\LeaveRequestNotification;
use App\Services\Hr\HrAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class LeaveRequestController extends Controller
{
    public function mine(Request $request): AnonymousResourceCollection
    {
        return LeaveRequestResource::collection(
            LeaveRequest::query()
                ->where('user_id', $request->user()->uuid)
                ->latest('created_at')
                ->paginate(20),
        );
    }

    public function store(StoreLeaveRequestInput $request): JsonResponse
    {
        $values = $request->validated();
        $leaveRequest = DB::transaction(function () use ($request, $values): ?LeaveRequest {
            $user = User::query()
                ->lockForUpdate()
                ->findOrFail($request->user()->uuid);

            $hasOverlap = $user->leaveRequests()
                ->whereIn('status', ['pending', 'approved'])
                ->whereDate('start_date', '<=', $values['end_date'])
                ->whereDate('end_date', '>=', $values['start_date'])
                ->exists();

            if ($hasOverlap) {
                return null;
            }

            return $user->leaveRequests()
                ->create($values + ['status' => 'pending'])
                ->load('user');
        });

        if (! $leaveRequest) {
            return response()->json([
                'message' => 'Une demande en attente ou approuvée couvre déjà une partie de cette période.',
            ], 409);
        }

        User::query()
            ->where('role', 'admin')
            ->get()
            ->each(fn (User $administrator) => $administrator->notify(
                new LeaveRequestNotification($leaveRequest, true),
            ));

        return LeaveRequestResource::make($leaveRequest)
            ->additional(['message' => 'Votre demande a été envoyée à l’administration.'])
            ->response()
            ->setStatusCode(201);
    }

    public function adminIndex(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'in:pending,approved,rejected'],
            'type' => ['sometimes', 'in:paid_leave,sick_leave,unpaid_leave,unjustified_absence'],
            'user_id' => ['sometimes', 'uuid', 'exists:users,uuid'],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return LeaveRequestResource::collection(
            LeaveRequest::query()
                ->with('user:uuid,name,last_name,email')
                ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
                ->when(isset($filters['type']), fn ($query) => $query->where('type', $filters['type']))
                ->when(isset($filters['user_id']), fn ($query) => $query->where('user_id', $filters['user_id']))
                ->when(filled($filters['search'] ?? null), fn ($query) => $query->whereHas('user', fn ($userQuery) => $userQuery
                    ->where('name', 'like', '%'.$filters['search'].'%')
                    ->orWhere('last_name', 'like', '%'.$filters['search'].'%')
                    ->orWhere('email', 'like', '%'.$filters['search'].'%')))
                ->when(isset($filters['from']), fn ($query) => $query->whereDate('end_date', '>=', $filters['from']))
                ->when(isset($filters['to']), fn ($query) => $query->whereDate('start_date', '<=', $filters['to']))
                ->latest('created_at')
                ->paginate(50),
        );
    }

    public function review(
        ReviewLeaveRequestInput $request,
        LeaveRequest $leaveRequest,
        HrAuditLogger $audit,
    ): JsonResponse {
        $reviewed = DB::transaction(function () use ($request, $leaveRequest): ?LeaveRequest {
            $lockedRequest = LeaveRequest::query()
                ->lockForUpdate()
                ->findOrFail($leaveRequest->uuid);

            if ($lockedRequest->status !== 'pending') {
                return null;
            }

            $lockedRequest->update([
                'status' => $request->validated('status'),
                'reviewed_by' => $request->user()->uuid,
                'reviewed_at' => now(),
                'admin_comment' => $request->validated('admin_comment'),
            ]);

            return $lockedRequest->refresh()->load('user');
        });

        if (! $reviewed) {
            return response()->json([
                'message' => 'Cette demande a déjà été traitée.',
            ], 409);
        }

        $audit->record($request->user(), 'leave_request_reviewed', 'leave_request', $reviewed->uuid, $reviewed->user, ['status' => 'pending'], ['status' => $reviewed->status, 'reviewed_at' => $reviewed->reviewed_at?->toIso8601String()]);

        $reviewed->user->notify(new LeaveRequestNotification($reviewed, false));

        return LeaveRequestResource::make($reviewed)
            ->additional(['message' => 'La décision a été enregistrée.'])
            ->response();
    }
}
