<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'work_site_id',
    'weekday',
    'start_time',
    'end_time',
    'grace_period_minutes',
    'is_active',
])]
class WorkSchedule extends Model
{
    use HasUuids;

    protected $primaryKey = 'uuid';

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
            'grace_period_minutes' => 'integer',
            'is_active' => 'boolean',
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

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class, 'work_schedule_id', 'uuid');
    }

    public function absenceAlerts(): HasMany
    {
        return $this->hasMany(AbsenceAlert::class, 'work_schedule_id', 'uuid');
    }
}
