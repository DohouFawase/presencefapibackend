<?php

namespace App\Repositories\Contracts\Attendance;

use App\Models\User;

interface AttendanceBadgeRepositoryInterface
{
    public function issueFor(User $user): string;

    public function findByToken(string $token): ?User;

    public function revokeFor(User $user): void;
}
