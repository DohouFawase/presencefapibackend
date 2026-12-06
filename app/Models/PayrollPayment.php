<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['employee_id', 'created_by', 'approved_by', 'period', 'amount', 'currency', 'scheduled_on', 'expected_on', 'status', 'approval_status', 'approved_at', 'employee_message', 'internal_reason', 'delay_notified_at', 'paid_at'])]
class PayrollPayment extends Model
{
    use HasUuids;

    protected $primaryKey = 'uuid';
    public $incrementing = false;
    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'scheduled_on' => 'date',
            'expected_on' => 'date',
            'internal_reason' => 'encrypted',
            'delay_notified_at' => 'datetime',
            'paid_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id', 'uuid');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'uuid');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by', 'uuid');
    }
}
