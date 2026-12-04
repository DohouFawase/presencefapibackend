<?php

namespace App\Http\Resources\V1;

use App\Models\WorkSite;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin WorkSite */
class WorkSiteResource extends JsonResource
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
            'name' => $this->name,
            'address' => $this->address,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'radius_meters' => $this->radius_meters,
            'timezone' => $this->timezone,
            'is_active' => $this->is_active,
            'schedules_count' => $this->whenCounted('schedules'),
        ];
    }
}
