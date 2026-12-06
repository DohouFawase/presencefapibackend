<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id', 'created_by', 'monthly_amount', 'currency', 'effective_from', 'effective_until'])]
class EmployeeCompensation extends Model
{
    use HasUuids;

    // "compensation" is uncountable in Laravel's English pluralizer.
    protected $table = 'employee_compensations';

    protected $primaryKey = 'uuid';

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['monthly_amount' => 'decimal:2', 'effective_from' => 'date', 'effective_until' => 'date'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id', 'uuid');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'uuid');
    }
}
