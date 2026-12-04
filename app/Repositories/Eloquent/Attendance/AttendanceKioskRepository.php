<?php

namespace App\Repositories\Eloquent\Attendance;

use App\Models\WorkSite;
use App\Repositories\Contracts\Attendance\AttendanceKioskRepositoryInterface;

class AttendanceKioskRepository implements AttendanceKioskRepositoryInterface
{
    public function issueFor(WorkSite $workSite): string
    {
        $token = bin2hex(random_bytes(32));

        $workSite->forceFill([
            'attendance_kiosk_token_hash' => hash('sha256', $token),
        ])->save();

        return $token;
    }

    public function findByToken(string $token): ?WorkSite
    {
        return WorkSite::query()
            ->where('attendance_kiosk_token_hash', hash('sha256', $token))
            ->where('is_active', true)
            ->first();
    }

    public function revokeFor(WorkSite $workSite): void
    {
        $workSite->forceFill(['attendance_kiosk_token_hash' => null])->save();
    }
}
