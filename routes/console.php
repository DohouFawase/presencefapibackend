<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('attendance:notify-absences')->everyMinute()->withoutOverlapping();
Schedule::command('daily-tasks:send-report')->everyMinute()->withoutOverlapping();
Schedule::command('birthdays:send-greetings')->dailyAt('08:00')->withoutOverlapping();
