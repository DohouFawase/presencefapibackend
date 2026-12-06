<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PayrollPaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $canSeeInternal = $request->user()?->role === 'admin' || $request->user()?->role === 'hr';

        return [
            'uuid' => $this->uuid,
            'employee_id' => $this->employee_id,
            'approval_status' => $this->approval_status,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'approved_by' => $canSeeInternal ? $this->approved_by : null,
            'approved_by_name' => $canSeeInternal && $this->relationLoaded('approver') && $this->approver ? trim($this->approver->name.' '.$this->approver->last_name) : null,
            'created_by' => $canSeeInternal ? $this->created_by : null,
            'created_by_name' => $canSeeInternal && $this->relationLoaded('creator') && $this->creator ? trim($this->creator->name.' '.$this->creator->last_name) : null,
            'employee' => $this->whenLoaded('employee', fn () => [
                'uuid' => $this->employee->uuid,
                'name' => $this->employee->name,
                'last_name' => $this->employee->last_name,
                'department' => $this->employee->department?->name,
            ]),
            'period' => $this->period,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'scheduled_on' => $this->scheduled_on?->toDateString(),
            'expected_on' => ($this->expected_on ?? $this->scheduled_on)?->toDateString(),
            'status' => $this->status,
            'employee_message' => $this->employee_message,
            'internal_reason' => $canSeeInternal ? $this->internal_reason : null,
            'delay_notified_at' => $this->delay_notified_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
