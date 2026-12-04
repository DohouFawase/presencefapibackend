<?php

namespace App\Repositories\Contracts\User;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface UserRepositoryInterface
{
    public function paginateEmployees(array $filters = []): LengthAwarePaginator;

    public function createEmployee(array $data): User;

    public function updateEmployee(User $user, array $data): User;

    public function deactivateEmployee(User $user): bool;

    public function activateEmployee(User $user): User;
}
