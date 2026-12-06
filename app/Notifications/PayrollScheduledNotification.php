<?php

namespace App\Notifications;

use App\Models\PayrollPayment;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

class PayrollScheduledNotification extends Notification
{
    public function __construct(public PayrollPayment $payment) {}

    public function via(object $notifiable): array
    {
        return ($notifiable->notification_preferences['salaryUpdates'] ?? true)
            ? ['database', 'broadcast']
            : [];
    }

    public function toArray(object $notifiable): array
    {
        $date = ($this->payment->expected_on ?? $this->payment->scheduled_on)->locale('fr')->translatedFormat('j F Y');

        return [
            'type' => 'payroll_payment_scheduled',
            'payment_id' => $this->payment->uuid,
            'period' => $this->payment->period,
            'expected_on' => $this->payment->expected_on?->toDateString() ?? $this->payment->scheduled_on->toDateString(),
            'message' => "Votre paie fixe pour {$this->payment->period} est approuvée. Le versement est prévu le {$date}.",
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }

    public function broadcastType(): string
    {
        return 'payroll.payment.scheduled';
    }
}
