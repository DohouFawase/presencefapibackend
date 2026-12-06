<?php

namespace App\Notifications;

use App\Models\LeaveRequest;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

class LeaveRequestNotification extends Notification
{
    public function __construct(
        public LeaveRequest $leaveRequest,
        public bool $submitted,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ($notifiable->notification_preferences['leaveRequests'] ?? true)
            ? ['database', 'broadcast']
            : [];
    }

    /**
     * @return array<string, string>
     */
    public function toArray(object $notifiable): array
    {
        $this->leaveRequest->loadMissing('user:uuid,name,last_name');
        $employeeName = trim(
            $this->leaveRequest->user->name.' '.$this->leaveRequest->user->last_name,
        );
        $typeLabel = self::typeLabel($this->leaveRequest->type);
        $dateRange = $this->leaveRequest->start_date->toDateString()
            .' — '.$this->leaveRequest->end_date->toDateString();
        $message = $this->submitted
            ? "{$employeeName} a soumis une demande : {$typeLabel} ({$dateRange})."
            : "Votre demande de {$typeLabel} ({$dateRange}) a été ".
                ($this->leaveRequest->status === 'approved' ? 'approuvée.' : 'refusée.');

        return [
            'type' => $this->submitted ? 'leave_request_submitted' : 'leave_request_reviewed',
            'employee_id' => $this->leaveRequest->user_id,
            'employee_name' => $employeeName,
            'leave_type' => $this->leaveRequest->type,
            'start_date' => $this->leaveRequest->start_date->toDateString(),
            'end_date' => $this->leaveRequest->end_date->toDateString(),
            'status' => $this->leaveRequest->status,
            'message' => $message,
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }

    public function broadcastType(): string
    {
        return 'leave.request.updated';
    }

    private static function typeLabel(string $type): string
    {
        return match ($type) {
            'paid_leave' => 'congé payé',
            'sick_leave' => 'absence maladie',
            'unpaid_leave' => 'congé sans solde',
            'unjustified_absence' => 'absence injustifiée',
            default => 'absence',
        };
    }
}
