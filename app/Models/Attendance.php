<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable([
    'user_id',
    'work_site_id',
    'work_schedule_id',
    'attendance_date',
    'checked_in_at',
    'check_in_latitude',
    'check_in_longitude',
    'check_in_distance_meters',
    'checked_out_at',
    'check_out_latitude',
    'check_out_longitude',
    'check_out_distance_meters',
])]
class Attendance extends Model
{
    use HasUuids;

    protected $primaryKey = 'uuid';

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date',
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
            'check_in_latitude' => 'float',
            'check_in_longitude' => 'float',
            'check_in_distance_meters' => 'float',
            'check_out_latitude' => 'float',
            'check_out_longitude' => 'float',
            'check_out_distance_meters' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'uuid');
    }

    public function workSite(): BelongsTo
    {
        return $this->belongsTo(WorkSite::class, 'work_site_id', 'uuid');
    }

    public function workSchedule(): BelongsTo
    {
        return $this->belongsTo(WorkSchedule::class, 'work_schedule_id', 'uuid');
    }

    public function isLateArrival(): bool
    {
        if (! $this->checked_in_at || ! $this->workSchedule || ! $this->workSite) {
            return false;
        }

        $timezone = $this->workSite->timezone ?? config('app.timezone');
        $graceEndsAt = Carbon::parse(
            $this->attendance_date->toDateString().' '.$this->workSchedule->start_time,
            $timezone,
        )->addMinutes($this->workSchedule->grace_period_minutes);

        return $this->checked_in_at->copy()->timezone($timezone)->greaterThan($graceEndsAt);
    }

    public function lateThresholdTime(): string
    {
        if (! $this->workSchedule) {
            return '08:45';
        }

        return Carbon::parse($this->attendance_date->toDateString().' '.$this->workSchedule->start_time)
            ->addMinutes($this->workSchedule->grace_period_minutes)
            ->format('H:i');
    }
}
