<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var User $user */
        $user = $this->route('user');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'last_name' => ['sometimes', 'required', 'string', 'max:255'],
            'job_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'hired_at' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'email' => [
                'sometimes',
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->uuid, 'uuid'),
            ],
            'phone' => ['sometimes', 'required', 'string', 'regex:/^(?=(?:\\D*\\d){7})[0-9+().\\s-]{7,30}$/'],
            'address' => ['sometimes', 'required', 'string', 'max:2000'],
            'birth_date' => ['sometimes', 'required', 'date_format:Y-m-d', 'before:today'],
            'department_id' => ['sometimes', 'nullable', 'uuid', 'exists:departments,uuid'],
            'photo' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'role' => ['prohibited'],
            'is_active' => ['prohibited'],
        ];
    }
}
