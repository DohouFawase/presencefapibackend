<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HrAuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'action' => $this->action,
            'entity_type' => $this->entity_type,
            'entity_id' => $this->entity_id,
            'before' => $this->before,
            'after' => $this->after,
            'created_at' => $this->created_at?->toIso8601String(),
            'actor' => $this->whenLoaded('actor', fn () => [
                'uuid' => $this->actor?->uuid,
                'name' => trim(($this->actor?->name ?? '').' '.($this->actor?->last_name ?? '')),
            ]),
            'employee' => $this->whenLoaded('employee', fn () => [
                'uuid' => $this->employee?->uuid,
                'name' => trim(($this->employee?->name ?? '').' '.($this->employee?->last_name ?? '')),
            ]),
        ];
    }
}
