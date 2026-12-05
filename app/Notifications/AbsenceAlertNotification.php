<?php

namespace App\Notifications;

use App\Models\AbsenceAlert;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

class AbsenceAlertNotification extends Notification
{
    public function __construct(public AbsenceAlert $alert) {}

    public function via(object $notifiable): array
    {
        return ($notifiable->notification_preferences['missingAttendance'] ?? true)
            ? ['database', 'broadcast']
            : [];
    }

    public function toArray(object $notifiable): array
    {
        $this->alert->loadMissing(['user:uuid,name', 'workSchedule.workSite:uuid,name']);

        return [
            'type' => 'employee_absence',
            'employee_id' => $this->alert->user_id,
            'employee_name' => $this->alert->user->name,
            'work_site' => $this->alert->workSchedule->workSite->name,
            'attendance_date' => $this->alert->attendance_date->toDateString(),
            'notified_at' => $this->alert->notified_at->toIso8601String(),
            'message' => "{$this->alert->user->name} n’a effectué aucun pointage pendant sa journée de travail.",
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }

    public function broadcastType(): string
    {
        return 'employee.absence.alert';
    }
}
