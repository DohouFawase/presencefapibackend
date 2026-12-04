<?php

namespace App\Http\Resources\V1;

use App\Models\Attendance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Attendance */
class AttendanceResource extends JsonResource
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
            'work_schedule_id' => $this->work_schedule_id,
            'attendance_date' => $this->attendance_date?->toDateString(),
            'checked_in_at' => $this->checked_in_at?->toIso8601String(),
            'is_late' => $this->isLateArrival(),
            'check_in_location' => [
                'latitude' => $this->check_in_latitude,
                'longitude' => $this->check_in_longitude,
                'distance_meters' => $this->check_in_distance_meters,
            ],
            'checked_out_at' => $this->checked_out_at?->toIso8601String(),
            'check_out_location' => [
                'latitude' => $this->check_out_latitude,
                'longitude' => $this->check_out_longitude,
                'distance_meters' => $this->check_out_distance_meters,
            ],
            'user' => $this->whenLoaded('user', fn () => UserResource::make($this->user)),
            'work_site' => $this->whenLoaded('workSite', fn () => WorkSiteResource::make($this->workSite)),
            'work_schedule' => $this->whenLoaded('workSchedule', fn () => WorkScheduleResource::make($this->workSchedule)),
        ];
    }
}
