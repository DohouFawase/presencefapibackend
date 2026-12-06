<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WorkScheduleTemplateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'description' => $this->description,
            'work_site_id' => $this->work_site_id,
            'work_site' => $this->whenLoaded('workSite', fn () => [
                'uuid' => $this->workSite->uuid,
                'name' => $this->workSite->name,
            ]),
            'weekdays' => $this->weekdays,
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'grace_period_minutes' => $this->grace_period_minutes,
            'is_active' => $this->is_active,
        ];
    }
}
