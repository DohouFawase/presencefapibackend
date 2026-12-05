<?php

namespace App\Repositories\Eloquent\User;

use App\Models\User;
use App\Repositories\Contracts\User\UserRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class UserRepository implements UserRepositoryInterface
{
    public function paginateEmployees(array $filters = []): LengthAwarePaginator
    {
        return User::query()
            ->with('department:uuid,name')
            ->where('role', 'employee')
            ->when(isset($filters['department_id']), fn ($query) => $query->where('department_id', $filters['department_id']))
            ->when(isset($filters['status']), fn ($query) => $query->where('is_active', $filters['status'] === 'active'))
            ->when(filled($filters['search'] ?? null), fn ($query) => $query->where(fn ($searchQuery) => $searchQuery
                ->where('name', 'like', '%'.$filters['search'].'%')
                ->orWhere('last_name', 'like', '%'.$filters['search'].'%')
                ->orWhere('email', 'like', '%'.$filters['search'].'%')
                ->orWhere('phone', 'like', '%'.$filters['search'].'%')))
            ->orderBy('name')
            ->orderBy('last_name')
            ->paginate(20);
    }

    public function createEmployee(array $data): User
    {
        return User::query()->create([
            'name' => $data['name'],
            'last_name' => $data['last_name'],
            'job_title' => $data['job_title'],
            'hired_at' => $data['hired_at'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'address' => $data['address'],
            'birth_date' => $data['birth_date'],
            'department_id' => $data['department_id'] ?? null,
            'photo_path' => $data['photo_path'] ?? null,
            'password' => $data['password'],
            'role' => 'employee',
        ]);
    }

    public function updateEmployee(User $user, array $data): User
    {
        $user->fill($data);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        return $user->refresh()->load('department:uuid,name');
    }

    public function deactivateEmployee(User $user): bool
    {
        return DB::transaction(function () use ($user): bool {
            $employee = User::query()->lockForUpdate()->findOrFail($user->uuid);

            if ($employee->attendances()->whereNull('checked_out_at')->exists()) {
                return false;
            }

            $employee->forceFill([
                'is_active' => false,
                'attendance_badge_token_hash' => null,
            ])->save();

            return true;
        });
    }

    public function activateEmployee(User $user): User
    {
        $user->forceFill(['is_active' => true])->save();

        return $user->refresh();
    }
}
