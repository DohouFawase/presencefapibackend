<?php

namespace App\Repositories\Contracts\WorkSchedule;

use App\Models\WorkSchedule;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface WorkScheduleRepositoryInterface
{
    public function paginate(): LengthAwarePaginator;

    public function create(array $data): WorkSchedule;

    public function assignWeekdays(string $userId, string $workSiteId, array $weekdays = [1, 2, 3, 4, 5]): void;

    public function show(WorkSchedule $workSchedule): WorkSchedule;

    public function update(WorkSchedule $workSchedule, array $data): WorkSchedule;

    public function delete(WorkSchedule $workSchedule): bool;
}
