<?php

namespace App\Repositories\Eloquent\WorkSchedule;

use App\Models\User;
use App\Models\WorkSchedule;
use App\Models\WorkSite;
use App\Repositories\Contracts\WorkSchedule\WorkScheduleRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;

class WorkScheduleRepository implements WorkScheduleRepositoryInterface
{
    public function paginate(): LengthAwarePaginator
    {
        return WorkSchedule::query()
            ->with(['user:uuid,name,email,role', 'workSite:uuid,name,address,timezone,radius_meters'])
            ->orderBy('weekday')
            ->orderBy('start_time')
            ->paginate(20);
    }

    public function create(array $data): WorkSchedule
    {
        $this->assertEmployeeAndActiveSite($data);

        return WorkSchedule::create($data)->load(['user', 'workSite']);
    }

    public function assignWeekdays(string $userId, string $workSiteId, array $weekdays = [1, 2, 3, 4, 5]): void
    {
        $data = [
            'user_id' => $userId,
            'work_site_id' => $workSiteId,
        ];
        $this->assertEmployeeAndActiveSite($data);

        foreach ($weekdays as $weekday) {
            WorkSchedule::query()->updateOrCreate(
                [
                    ...$data,
                    'weekday' => $weekday,
                ],
                [
                    'start_time' => '08:30:00',
                    'end_time' => '18:00:00',
                    'grace_period_minutes' => 15,
                    'is_active' => true,
                ],
            );
        }
    }

    public function show(WorkSchedule $workSchedule): WorkSchedule
    {
        return $workSchedule->load(['user', 'workSite']);
    }

    public function update(WorkSchedule $workSchedule, array $data): WorkSchedule
    {
        $this->assertEmployeeAndActiveSite($data);
        $workSchedule->update($data);

        return $workSchedule->refresh()->load(['user', 'workSite']);
    }

    public function delete(WorkSchedule $workSchedule): bool
    {
        if ($workSchedule->attendances()->exists()) {
            return false;
        }

        return (bool) $workSchedule->delete();
    }

    private function assertEmployeeAndActiveSite(array $data): void
    {
        $user = isset($data['user_id']) ? User::find($data['user_id']) : null;
        $site = isset($data['work_site_id']) ? WorkSite::find($data['work_site_id']) : null;

        if ($user && $user->role !== 'employee') {
            throw ValidationException::withMessages([
                'user_id' => ['Un horaire doit être attribué à un compte employé.'],
            ]);
        }

        if ($site && ! $site->is_active) {
            throw ValidationException::withMessages([
                'work_site_id' => ['Un site inactif ne peut pas recevoir de nouvel horaire.'],
            ]);
        }
    }
}
