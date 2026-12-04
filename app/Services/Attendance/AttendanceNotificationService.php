<?php

namespace App\Services\Attendance;

use App\Models\AbsenceAlert;
use App\Models\Attendance;
use App\Models\User;
use App\Notifications\LateArrivalNotification;

class AttendanceNotificationService
{
    public function notifyLateArrival(Attendance $attendance): void
    {
        if (! $attendance->isLateArrival()) {
            return;
        }

        AbsenceAlert::query()
            ->where('work_schedule_id', $attendance->work_schedule_id)
            ->whereDate('attendance_date', $attendance->attendance_date)
            ->delete();

        $administrators = User::query()->where('role', 'admin')->get();

        foreach ($administrators as $administrator) {
            $administrator->notifications()
                ->where('data->type', 'employee_absence')
                ->where('data->employee_id', $attendance->user_id)
                ->where('data->attendance_date', $attendance->attendance_date->toDateString())
                ->delete();

            $administrator->notify(new LateArrivalNotification($attendance));
        }
    }
}
