<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeLifecycleTaskResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'employee_id' => $this->employee_id,
            'phase' => $this->phase,
            'title' => $this->title,
            'completed_at' => $this->completed_at?->toIso8601String(),
            'completed_by' => $this->completed_by,
            'completed_by_name' => $this->whenLoaded('completedBy', fn () => $this->completedBy ? trim($this->completedBy->name.' '.$this->completedBy->last_name) : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
