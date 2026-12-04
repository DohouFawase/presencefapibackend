<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\NotificationResource;
use App\Repositories\Contracts\Notification\NotificationRepositoryInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class NotificationController extends Controller
{
    public function __construct(private readonly NotificationRepositoryInterface $notifications) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'in:read,unread'],
            'type' => ['sometimes', 'string', 'max:100'],
        ]);

        return NotificationResource::collection($this->notifications->paginateForUser($request->user(), $filters));
    }

    public function markAsRead(Request $request, string $notificationId): JsonResponse
    {
        $this->notifications->markAsRead($request->user(), $notificationId);

        return response()->json(['message' => 'Notification marquée comme lue.']);
    }
}
