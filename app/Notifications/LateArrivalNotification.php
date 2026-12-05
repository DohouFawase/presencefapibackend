<?php

namespace App\Notifications;

use App\Models\Attendance;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

class LateArrivalNotification extends Notification
{
    public function __construct(public Attendance $attendance) {}

    public function via(object $notifiable): array
    {
        return ($notifiable->notification_preferences['lateArrivals'] ?? true)
            ? ['database', 'broadcast']
            : [];
    }

    public function toArray(object $notifiable): array
    {
        $this->attendance->loadMissing(['user:uuid,name,last_name', 'workSite:uuid,name,timezone', 'workSchedule:uuid,start_time,grace_period_minutes']);
        $name = trim($this->attendance->user->name.' '.$this->attendance->user->last_name);
        $timezone = $this->attendance->workSite->timezone;
        $checkedInAt = $this->attendance->checked_in_at->copy()->timezone($timezone);
        $graceEndsAt = $checkedInAt->copy()->setTimeFromTimeString($this->attendance->workSchedule->start_time)
            ->addMinutes($this->attendance->workSchedule->grace_period_minutes);
        $lateMinutes = max(1, (int) $graceEndsAt->diffInMinutes($checkedInAt));
        $time = $checkedInAt->format('H:i');

        return [
            'type' => 'late_arrival',
            'employee_id' => $this->attendance->user_id,
            'employee_name' => $name,
            'work_site' => $this->attendance->workSite->name,
            'attendance_date' => $this->attendance->attendance_date->toDateString(),
            'checked_in_at' => $checkedInAt->toIso8601String(),
            'late_minutes' => $lateMinutes,
            'message' => "{$name} est arrivé(e) en retard à {$time}, {$lateMinutes} min après la fin de la marge.",
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }

    public function broadcastType(): string
    {
        return 'employee.attendance.late';
    }
}
