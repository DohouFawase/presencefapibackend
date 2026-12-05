<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'job_title' => ['required', 'string', 'max:255'],
            'hired_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'regex:/^(?=(?:\\D*\\d){7})[0-9+().\\s-]{7,30}$/'],
            'address' => ['required', 'string', 'max:2000'],
            'birth_date' => ['required', 'date_format:Y-m-d', 'before:today'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'work_site_id' => ['required', 'uuid', 'exists:work_sites,uuid'],
            'department_id' => ['nullable', 'uuid', 'exists:departments,uuid,is_active,1'],
            'workdays' => ['sometimes', 'required', 'array', 'min:1', 'max:5'],
            'workdays.*' => ['required', 'integer', 'between:1,5', 'distinct'],
            'role' => ['prohibited'],
            'is_active' => ['prohibited'],
        ];
    }
}
