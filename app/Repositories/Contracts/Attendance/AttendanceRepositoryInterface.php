<?php

namespace App\Repositories\Contracts\Attendance;

use App\Models\Attendance;
use App\Models\User;
use App\Models\WorkSite;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface AttendanceRepositoryInterface
{
    public function paginateForUser(User $user): LengthAwarePaginator;

    public function paginateForAdministration(array $filters): LengthAwarePaginator;

    public function checkIn(User $user, array $location, ?WorkSite $workSite = null): Attendance;

    public function checkOut(User $user, array $location, ?WorkSite $workSite = null): Attendance;
}
