<?php

namespace App\Repositories\Contracts\Attendance;

use App\Models\WorkSite;

interface AttendanceKioskRepositoryInterface
{
    public function issueFor(WorkSite $workSite): string;

    public function findByToken(string $token): ?WorkSite;

    public function revokeFor(WorkSite $workSite): void;
}
