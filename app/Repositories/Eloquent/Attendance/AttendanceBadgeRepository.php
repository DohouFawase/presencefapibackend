<?php

namespace App\Repositories\Eloquent\Attendance;

use App\Models\User;
use App\Repositories\Contracts\Attendance\AttendanceBadgeRepositoryInterface;

class AttendanceBadgeRepository implements AttendanceBadgeRepositoryInterface
{
    public function issueFor(User $user): string
    {
        $token = bin2hex(random_bytes(32));

        $user->forceFill([
            'attendance_badge_token_hash' => hash('sha256', $token),
        ])->save();

        return $token;
    }

    public function findByToken(string $token): ?User
    {
        return User::query()
            ->where('attendance_badge_token_hash', hash('sha256', $token))
            ->first();
    }

    public function revokeFor(User $user): void
    {
        $user->forceFill(['attendance_badge_token_hash' => null])->save();
    }
}
