<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeHrRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'employee_id' => $this->employee_id,
            'employee' => $this->whenLoaded('employee', fn () => [
                'uuid' => $this->employee->uuid,
                'name' => $this->employee->name,
                'last_name' => $this->employee->last_name,
                'email' => $this->employee->email,
                'department' => $this->employee->department?->name,
            ]),
            'type' => $this->type,
            'reason' => $this->reason,
            'requested_effective_date' => $this->requested_effective_date?->toDateString(),
            'requested_monthly_amount' => $this->requested_monthly_amount,
            'status' => $this->status,
            'review_response' => $this->review_response,
            'approved_monthly_amount' => $this->approved_monthly_amount,
            'approved_effective_date' => $this->approved_effective_date?->toDateString(),
            'reviewer_name' => $this->whenLoaded('reviewer', fn () => $this->reviewer ? trim($this->reviewer->name.' '.$this->reviewer->last_name) : null),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
