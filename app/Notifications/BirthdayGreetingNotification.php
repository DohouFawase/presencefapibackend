<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Notification;

class BirthdayGreetingNotification extends Notification
{
    public function __construct(public int $year) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ($notifiable->notification_preferences['birthdayGreetings'] ?? true)
            ? ['database', 'broadcast']
            : [];
    }

    /** @return array<string, int|string> */
    public function toArray(object $notifiable): array
    {
        $name = trim($notifiable->name.' '.$notifiable->last_name);

        return [
            'type' => 'birthday_greeting',
            'year' => $this->year,
            'message' => "Joyeux anniversaire, {$name} ! Toute l’équipe vous souhaite une magnifique journée.",
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }

    public function broadcastType(): string
    {
        return 'employee.birthday.greeting';
    }
}
