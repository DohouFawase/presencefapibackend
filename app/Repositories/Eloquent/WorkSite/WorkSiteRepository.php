<?php

namespace App\Repositories\Eloquent\WorkSite;

use App\Models\WorkSite;
use App\Repositories\Contracts\WorkSite\WorkSiteRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class WorkSiteRepository implements WorkSiteRepositoryInterface
{
    public function paginate(array $filters = []): LengthAwarePaginator
    {
        return WorkSite::query()
            ->withCount('schedules')
            ->when(isset($filters['status']), fn ($query) => $query->where('is_active', $filters['status'] === 'active'))
            ->when(filled($filters['search'] ?? null), fn ($query) => $query->where(fn ($searchQuery) => $searchQuery
                ->where('name', 'like', '%'.$filters['search'].'%')
                ->orWhere('address', 'like', '%'.$filters['search'].'%')))
            ->orderBy('name')
            ->paginate(20);
    }

    public function create(array $data): WorkSite
    {
        return WorkSite::create($data);
    }

    public function show(WorkSite $workSite): WorkSite
    {
        return $workSite->loadCount('schedules');
    }

    public function update(WorkSite $workSite, array $data): WorkSite
    {
        $workSite->update($data);

        return $workSite->refresh();
    }

    public function delete(WorkSite $workSite): bool
    {
        if ($workSite->schedules()->exists()) {
            return false;
        }

        return (bool) $workSite->delete();
    }
}
