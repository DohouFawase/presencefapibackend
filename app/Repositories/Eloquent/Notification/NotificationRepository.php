<?php

namespace App\Repositories\Eloquent\Notification;

use App\Models\User;
use App\Repositories\Contracts\Notification\NotificationRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class NotificationRepository implements NotificationRepositoryInterface
{
    public function paginateForUser(User $user, array $filters = []): LengthAwarePaginator
    {
        return $user->notifications()
            ->when(isset($filters['status']), fn ($query) => $filters['status'] === 'read'
                ? $query->whereNotNull('read_at')
                : $query->whereNull('read_at'))
            ->when(isset($filters['type']), fn ($query) => $query->where('data->type', $filters['type']))
            ->latest()->paginate(20);
    }

    public function markAsRead(User $user, string $notificationId): void
    {
        $user->notifications()->findOrFail($notificationId)->markAsRead();
    }
}
