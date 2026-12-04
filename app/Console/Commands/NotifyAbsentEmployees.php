<?php

namespace App\Console\Commands;

use App\Models\AbsenceAlert;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Notifications\AbsenceAlertNotification;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

#[Signature('attendance:notify-absences')]
#[Description('Notify administrators about employees missing a scheduled check-in')]
class NotifyAbsentEmployees extends Command
{
    public function handle(): int
    {
        $administrators = User::query()->where('role', 'admin')->get();

        if ($administrators->isEmpty()) {
            $message = 'No administrator account is configured to receive absence alerts.';
            Log::error($message);
            $this->error($message);

            return self::FAILURE;
        }

        $createdAlerts = 0;
        $schedules = WorkSchedule::query()
            ->where('is_active', true)
            ->with(['user:uuid,name,is_active', 'workSite:uuid,name,timezone'])
            ->get();

        foreach ($schedules as $schedule) {
            if (! $schedule->user->is_active) {
                continue;
            }

            $timezone = $schedule->workSite->timezone;
            $localNow = Carbon::now($timezone);

            if ($schedule->weekday !== $localNow->isoWeekday()) {
                continue;
            }

            $attendanceDate = $localNow->toDateString();
            $scheduledEnd = Carbon::parse(
                "{$attendanceDate} {$schedule->end_time}",
                $timezone,
            );

            if ($localNow->lt($scheduledEnd)) {
                continue;
            }

            $approvedLeaveExists = LeaveRequest::query()
                ->where('user_id', $schedule->user_id)
                ->where('status', 'approved')
                ->whereDate('start_date', '<=', $attendanceDate)
                ->whereDate('end_date', '>=', $attendanceDate)
                ->exists();

            if ($approvedLeaveExists) {
                continue;
            }

            $attendanceExists = Attendance::query()
                ->where('work_schedule_id', $schedule->uuid)
                ->whereDate('attendance_date', $attendanceDate)
                ->exists();

            if ($attendanceExists) {
                continue;
            }

            DB::transaction(function () use ($schedule, $attendanceDate, $administrators, &$createdAlerts): void {
                $alreadyNotified = AbsenceAlert::query()
                    ->where('work_schedule_id', $schedule->uuid)
                    ->whereDate('attendance_date', $attendanceDate)
                    ->exists();

                if ($alreadyNotified) {
                    return;
                }

                $alert = AbsenceAlert::create([
                    'user_id' => $schedule->user_id,
                    'work_schedule_id' => $schedule->uuid,
                    'attendance_date' => $attendanceDate,
                    'notified_at' => now(),
                ]);

                foreach ($administrators as $administrator) {
                    $administrator->notify(new AbsenceAlertNotification($alert));
                }

                $createdAlerts++;
            });
        }

        $this->info("Created {$createdAlerts} absence alert(s).");

        return self::SUCCESS;
    }
}
