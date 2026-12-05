<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name', 'description', 'work_site_id', 'weekdays', 'start_time', 'end_time', 'grace_period_minutes', 'is_active'])]
class WorkScheduleTemplate extends Model
{
    use HasUuids;

    protected $primaryKey = 'uuid';

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['weekdays' => 'array', 'grace_period_minutes' => 'integer', 'is_active' => 'boolean'];
    }

    public function workSite(): BelongsTo
    {
        return $this->belongsTo(WorkSite::class, 'work_site_id', 'uuid');
    }
}
