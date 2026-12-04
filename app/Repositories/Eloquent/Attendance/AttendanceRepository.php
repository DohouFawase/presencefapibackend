<?php

namespace App\Repositories\Eloquent\Attendance;

use App\Exceptions\Attendance\AttendanceActionException;
use App\Models\Attendance;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Models\WorkSite;
use App\Repositories\Contracts\Attendance\AttendanceRepositoryInterface;
use App\Services\Attendance\GeofenceService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class AttendanceRepository implements AttendanceRepositoryInterface
{
    public function __construct(private readonly GeofenceService $geofence) {}

    public function paginateForUser(User $user): LengthAwarePaginator
    {
        return $user->attendances()
            ->with(['workSite:uuid,name,address,timezone', 'workSchedule:uuid,weekday,start_time,end_time,grace_period_minutes'])
            ->latest('attendance_date')
            ->paginate(20);
    }

    public function paginateForAdministration(array $filters): LengthAwarePaginator
    {
        return Attendance::query()
            ->with(['user:uuid,name,email', 'workSite:uuid,name,timezone', 'workSchedule:uuid,weekday,start_time,end_time,grace_period_minutes'])
            ->when(isset($filters['user_id']), fn ($query) => $query->where('user_id', $filters['user_id']))
            ->when(isset($filters['work_site_id']), fn ($query) => $query->where('work_site_id', $filters['work_site_id']))
            ->when(isset($filters['date']), fn ($query) => $query->whereDate('attendance_date', $filters['date']))
            ->when(isset($filters['from']), fn ($query) => $query->whereDate('attendance_date', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($query) => $query->whereDate('attendance_date', '<=', $filters['to']))
            ->latest('attendance_date')
            ->paginate(50);
    }

    public function checkIn(User $user, array $location, ?WorkSite $workSite = null): Attendance
    {
        $now = now();
        $schedules = $user->workSchedules()
            ->where('is_active', true)
            ->with('workSite');

        if ($workSite) {
            $schedules->where('work_site_id', $workSite->uuid);
        }

        $schedule = $schedules->get()
            ->filter(function (WorkSchedule $candidate) use ($now): bool {
                $localNow = $now->copy()->timezone($candidate->workSite->timezone);

                return $candidate->weekday === $localNow->isoWeekday()
                    && $candidate->workSite->is_active
                    && $candidate->end_time > $localNow->format('H:i:s');
            })
            ->sortBy(function (WorkSchedule $candidate) use ($now): int {
                $localNow = $now->copy()->timezone($candidate->workSite->timezone);
                $shiftStart = $localNow->copy()->setTimeFromTimeString($candidate->start_time);

                return abs($shiftStart->getTimestamp() - $localNow->getTimestamp());
            })
            ->first();

        if (! $schedule) {
            if ($user->attendances()->whereNull('checked_out_at')->exists()) {
                throw new AttendanceActionException(
                    'Le pointage d’arrivée est déjà enregistré et doit être clôturé.',
                    409,
                );
            }

            throw new AttendanceActionException(
                'Aucun horaire de travail actif ne permet un pointage maintenant.',
                422,
            );
        }

        $distance = $this->geofence->distanceInMeters(
            (float) $location['latitude'],
            (float) $location['longitude'],
            $schedule->workSite,
        );

        if ($distance > $schedule->workSite->radius_meters) {
            throw new AttendanceActionException(
                'Vous êtes en dehors du périmètre autorisé pour ce site.',
                403,
                'outside_work_site_geofence',
                [
                    'distance_meters' => round($distance, 2),
                    'allowed_radius_meters' => $schedule->workSite->radius_meters,
                ],
            );
        }

        $localDate = $now->copy()->timezone($schedule->workSite->timezone)->toDateString();

        return DB::transaction(function () use ($schedule, $user, $location, $distance, $localDate, $now): Attendance {
            User::query()->lockForUpdate()->findOrFail($user->uuid);

            if ($user->attendances()->whereDate('attendance_date', $localDate)->exists()) {
                throw new AttendanceActionException(
                    'Un pointage d’arrivée est déjà enregistré pour cette journée.',
                    409,
                );
            }

            if ($user->attendances()->whereNull('checked_out_at')->exists()) {
                throw new AttendanceActionException(
                    'Le pointage d’arrivée est déjà enregistré et doit être clôturé.',
                    409,
                );
            }

            $lockedSchedule = WorkSchedule::query()->lockForUpdate()->findOrFail($schedule->uuid);

            return Attendance::create([
                'user_id' => $user->uuid,
                'work_site_id' => $lockedSchedule->work_site_id,
                'work_schedule_id' => $lockedSchedule->uuid,
                'attendance_date' => $localDate,
                'checked_in_at' => $now,
                'check_in_latitude' => $location['latitude'],
                'check_in_longitude' => $location['longitude'],
                'check_in_distance_meters' => round($distance, 2),
            ])->load(['workSite', 'workSchedule']);
        });
    }

    public function checkOut(User $user, array $location, ?WorkSite $workSite = null): Attendance
    {
        return DB::transaction(function () use ($user, $location, $workSite): Attendance {
            User::query()->lockForUpdate()->findOrFail($user->uuid);

            $attendances = $user->attendances()
                ->with('workSite')
                ->whereNull('checked_out_at');

            if ($workSite) {
                $attendances->where('work_site_id', $workSite->uuid);
            }

            $attendance = $attendances
                ->latest('checked_in_at')
                ->lockForUpdate()
                ->first();

            if (! $attendance) {
                $localDate = now()
                    ->copy()
                    ->timezone($workSite?->timezone ?? config('app.timezone'))
                    ->toDateString();
                $alreadyCheckedOut = $user->attendances()
                    ->whereDate('attendance_date', $localDate)
                    ->whereNotNull('checked_out_at')
                    ->when($workSite, fn ($query) => $query->where('work_site_id', $workSite->uuid))
                    ->exists();

                if ($alreadyCheckedOut) {
                    throw new AttendanceActionException(
                        'Le pointage de départ est déjà enregistré pour cette journée.',
                        409,
                    );
                }

                throw new AttendanceActionException(
                    'Aucun pointage d’arrivée à clôturer.',
                    422,
                );
            }

            $distance = $this->geofence->distanceInMeters(
                (float) $location['latitude'],
                (float) $location['longitude'],
                $attendance->workSite,
            );

            if ($distance > $attendance->workSite->radius_meters) {
                throw new AttendanceActionException(
                    'Vous êtes en dehors du périmètre autorisé pour ce site.',
                    403,
                    'outside_work_site_geofence',
                    [
                        'distance_meters' => round($distance, 2),
                        'allowed_radius_meters' => $attendance->workSite->radius_meters,
                    ],
                );
            }

            $attendance->update([
                'checked_out_at' => now(),
                'check_out_latitude' => $location['latitude'],
                'check_out_longitude' => $location['longitude'],
                'check_out_distance_meters' => round($distance, 2),
            ]);

            return $attendance->refresh()->load(['workSite', 'workSchedule']);
        });
    }
}
