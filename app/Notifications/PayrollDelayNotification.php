<?php

namespace App\Notifications;

use App\Models\PayrollPayment;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

class PayrollDelayNotification extends Notification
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
        $name = trim($notifiable->name.' '.$notifiable->last_name);
        $newDate = $this->payment->expected_on->locale('fr')->translatedFormat('j F Y');
        $days = max(0, $this->payment->scheduled_on->diffInDays($this->payment->expected_on, false));
        $message = "Bonjour {$name}, le versement de votre salaire fixe pour {$this->payment->period} est reporté. La nouvelle date prévue est le {$newDate}";
        $message .= $days > 0 ? " (décalage de {$days} jour(s))." : '.';
        if ($this->payment->employee_message) {
            $message .= ' '.$this->payment->employee_message;
        }

        return [
            'type' => 'payroll_payment_delayed',
            'payment_id' => $this->payment->uuid,
            'period' => $this->payment->period,
            'scheduled_on' => $this->payment->scheduled_on->toDateString(),
            'expected_on' => $this->payment->expected_on->toDateString(),
            'delay_days' => $days,
            'message' => $message,
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }

    public function broadcastType(): string
    {
        return 'payroll.payment.delayed';
    }
}
