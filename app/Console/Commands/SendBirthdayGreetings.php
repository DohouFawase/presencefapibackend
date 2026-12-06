<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\BirthdayGreetingNotification;
use Illuminate\Console\Command;

class SendBirthdayGreetings extends Command
{
    protected $signature = 'birthdays:send-greetings';

    protected $description = 'Send a birthday greeting to each account on their birthday';

    public function handle(): int
    {
        $today = today();
        $users = User::query()
            ->where('is_active', true)
            ->whereNotNull('birth_date')
            ->whereMonth('birth_date', $today->month)
            ->whereDay('birth_date', $today->day)
            ->get();
        $sent = 0;

        foreach ($users as $user) {
            if (($user->notification_preferences['birthdayGreetings'] ?? true) === false) {
                continue;
            }

            $alreadySent = $user->notifications()
                ->where('type', BirthdayGreetingNotification::class)
                ->where('data->year', $today->year)
                ->exists();

            if ($alreadySent) {
                continue;
            }

            $user->notify(new BirthdayGreetingNotification($today->year));
            $sent++;
        }

        $this->info("Sent {$sent} birthday greeting(s).");

        return self::SUCCESS;
    }
}
