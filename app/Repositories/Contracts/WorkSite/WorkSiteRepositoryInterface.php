<?php

namespace App\Repositories\Contracts\WorkSite;

use App\Models\WorkSite;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface WorkSiteRepositoryInterface
{
    public function paginate(array $filters = []): LengthAwarePaginator;

    public function create(array $data): WorkSite;

    public function show(WorkSite $workSite): WorkSite;

    public function update(WorkSite $workSite, array $data): WorkSite;

    public function delete(WorkSite $workSite): bool;
}
