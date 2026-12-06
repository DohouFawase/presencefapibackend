<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id', 'reviewed_by', 'type', 'reason', 'requested_effective_date', 'requested_monthly_amount', 'status', 'review_response', 'approved_monthly_amount', 'approved_effective_date', 'reviewed_at'])]
class EmployeeHrRequest extends Model
{
    use HasUuids;

    protected $primaryKey = 'uuid';
    public $incrementing = false;
    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'requested_effective_date' => 'date',
            'requested_monthly_amount' => 'decimal:2',
            'approved_effective_date' => 'date',
            'approved_monthly_amount' => 'decimal:2',
            'reviewed_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id', 'uuid');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by', 'uuid');
    }
}
