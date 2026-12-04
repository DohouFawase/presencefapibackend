<?php

namespace App\Console\Commands;

use App\Mail\DailyTaskReportMail;
use App\Models\DailyTask;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

#[Signature('daily-tasks:send-report')]
#[Description('Email administrators the daily employee task report at 17:45')]
class SendDailyTaskReport extends Command
{
    private const REPORT_TIMEZONE = 'Africa/Porto-Novo';

    public function handle(): int
    {
        $now = Carbon::now(self::REPORT_TIMEZONE);

        if ($now->format('H:i') < '17:45') {
            return self::SUCCESS;
        }

        $administrators = User::query()
            ->where('role', 'admin')
            ->where('is_active', true)
            ->pluck('email');

        if ($administrators->isEmpty()) {
            Log::error('Daily task report could not be sent because no active administrator exists.');

            return self::FAILURE;
        }

        $reportDate = $now->toDateString();

        try {
            $sent = DB::transaction(function () use ($administrators, $reportDate): bool {
                DB::table('daily_task_report_runs')->insertOrIgnore([
                    'report_date' => $reportDate,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $run = DB::table('daily_task_report_runs')
                    ->where('report_date', $reportDate)
                    ->lockForUpdate()
                    ->first();

                if ($run?->sent_at !== null) {
                    return false;
                }

                $employees = User::query()
                    ->where('role', 'employee')
                    ->where('is_active', true)
                    ->with(['dailyTasks' => fn ($query) => $query
                        ->whereDate('task_date', $reportDate)
                        ->orderBy('created_at')])
                    ->orderBy('name')
                    ->orderBy('last_name')
                    ->get()
                    ->map(fn (User $employee): array => [
                        'employee_name' => trim($employee->name.' '.$employee->last_name),
                        'tasks' => $employee->dailyTasks->map(fn (DailyTask $task): array => [
                            'title' => $task->title,
                            'description' => $task->description,
                            'completed' => $task->completed_at !== null,
                            'completed_at' => $task->completed_at?->copy()
                                ->timezone(self::REPORT_TIMEZONE)
                                ->format('H:i'),
                        ])->all(),
                    ])
                    ->all();

                Mail::to($administrators->all())->send(
                    new DailyTaskReportMail($reportDate, $employees),
                );

                DB::table('daily_task_report_runs')
                    ->where('report_date', $reportDate)
                    ->update([
                        'sent_at' => now(),
                        'updated_at' => now(),
                    ]);

                return true;
            });
        } catch (\Throwable $exception) {
            Log::error('Daily task report could not be sent.', [
                'report_date' => $reportDate,
                'exception' => $exception,
            ]);
            $this->error('The daily task report could not be sent.');

            return self::FAILURE;
        }

        $this->info($sent ? "Daily task report sent for {$reportDate}." : "Daily task report already sent for {$reportDate}.");

        return self::SUCCESS;
    }
}
