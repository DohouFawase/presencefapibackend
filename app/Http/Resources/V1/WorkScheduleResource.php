<?php

namespace App\Http\Resources\V1;

use App\Models\WorkSchedule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WorkSchedule */
class WorkScheduleResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'user_id' => $this->user_id,
            'work_site_id' => $this->work_site_id,
            'weekday' => $this->weekday,
            'start_time' => substr((string) $this->start_time, 0, 5),
            'end_time' => substr((string) $this->end_time, 0, 5),
            'grace_period_minutes' => $this->grace_period_minutes,
            'is_active' => $this->is_active,
            'user' => $this->whenLoaded('user', fn () => UserResource::make($this->user)),
            'work_site' => $this->whenLoaded('workSite', fn () => WorkSiteResource::make($this->workSite)),
        ];
    }
}
