<?php

namespace App\Notifications;

use App\Models\PayrollPayment;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

class PayrollPaidNotification extends Notification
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
        return [
            'type' => 'payroll_payment_paid',
            'payment_id' => $this->payment->uuid,
            'period' => $this->payment->period,
            'amount' => $this->payment->amount,
            'currency' => $this->payment->currency,
            'message' => "Le versement de votre salaire fixe pour {$this->payment->period} a été marqué comme effectué.",
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }

    public function broadcastType(): string
    {
        return 'payroll.payment.paid';
    }
}
