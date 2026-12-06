<?php

namespace App\Notifications;

use App\Models\EmployeeHrRequest;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

class HrRequestSubmittedNotification extends Notification
{
    public function __construct(public EmployeeHrRequest $request) {}

    public function via(object $notifiable): array
    {
        return ($notifiable->notification_preferences['hrRequests'] ?? true) ? ['database', 'broadcast'] : [];
    }

    public function toArray(object $notifiable): array
    {
        $employeeName = trim($this->request->employee->name.' '.$this->request->employee->last_name);
        $type = match ($this->request->type) {
            'resignation' => 'une demande de démission',
            'salary_increase' => 'une demande d’augmentation',
            default => 'une demande RH',
        };

        return [
            'type' => 'hr_request_submitted',
            'request_id' => $this->request->uuid,
            'employee_id' => $this->request->employee_id,
            'employee_name' => $employeeName,
            'request_type' => $this->request->type,
            'message' => "{$employeeName} a soumis {$type}.",
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }

    public function broadcastType(): string
    {
        return 'hr.request.submitted';
    }
}
