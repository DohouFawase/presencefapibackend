<?php

namespace App\Notifications;

use App\Models\EmployeeHrRequest;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

class HrRequestReviewedNotification extends Notification
{
    public function __construct(public EmployeeHrRequest $request) {}

    public function via(object $notifiable): array
    {
        return ($notifiable->notification_preferences['hrRequests'] ?? true) ? ['database', 'broadcast'] : [];
    }

    public function toArray(object $notifiable): array
    {
        $label = match ($this->request->type) {
            'resignation' => 'votre demande de démission',
            'salary_increase' => 'votre demande d’augmentation',
            default => 'votre demande RH',
        };
        $status = $this->request->status === 'approved' ? 'a été approuvée' : 'a été refusée';
        $message = "Le RH a examiné {$label} : {$status}.";
        if ($this->request->review_response) {
            $message .= ' '.$this->request->review_response;
        }

        return [
            'type' => 'hr_request_reviewed',
            'request_id' => $this->request->uuid,
            'request_type' => $this->request->type,
            'status' => $this->request->status,
            'message' => $message,
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }

    public function broadcastType(): string
    {
        return 'hr.request.reviewed';
    }
}
