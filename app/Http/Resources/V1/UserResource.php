<?php

namespace App\Http\Resources\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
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
            'last_name' => $this->last_name,
            'job_title' => $this->job_title,
            'hired_at' => $this->hired_at?->toDateString(),
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => $this->address,
            'birth_date' => $this->birth_date?->toDateString(),
            'photo_url' => $this->photo_path
                ? '/api/backend/v1/users/'.$this->uuid.'/photo'
                : null,
            'role' => $this->role,
            'department_id' => $this->department_id,
            'department' => $this->whenLoaded('department', fn () => [
                'uuid' => $this->department?->uuid,
                'name' => $this->department?->name,
            ]),
            'is_active' => $this->is_active,
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
            'last_login_at' => $this->last_login_at?->toIso8601String(),
        ];
    }
}
