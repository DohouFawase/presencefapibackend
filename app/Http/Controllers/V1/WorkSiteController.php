<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\WorkSiteResource;
use App\Models\WorkSite;
use App\Repositories\Contracts\WorkSite\WorkSiteRepositoryInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\JsonResponse;


class WorkSiteController extends Controller
{
    public function __construct(private readonly WorkSiteRepositoryInterface $workSites) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        return WorkSiteResource::collection($this->workSites->paginate($filters));
    }

    public function store(Request $request)
    {
        $workSite = $this->workSites->create($request->validate($this->rules()));

        return WorkSiteResource::make($workSite)->response()->setStatusCode(201);
    }

    public function show(WorkSite $workSite)
    {
        return WorkSiteResource::make($this->workSites->show($workSite))->response();
    }

    public function update(Request $request, WorkSite $workSite)
    {
        $workSite = $this->workSites->update($workSite, $request->validate($this->rules(true)));

        return WorkSiteResource::make($workSite)->response();
    }

    public function destroy(WorkSite $workSite): JsonResponse
    {
        if (! $this->workSites->delete($workSite)) {
            return response()->json([
                'message' => 'Ce site ne peut pas être supprimé car des horaires lui sont associés.',
            ], 409);
        }

        return response()->json(status: 204);
    }

    private function rules(bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return [
            'name' => [$required, 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'latitude' => [$required, 'numeric', 'between:-90,90'],
            'longitude' => [$required, 'numeric', 'between:-180,180'],
            'radius_meters' => [$partial ? 'sometimes' : 'nullable', 'integer', 'between:1,10000'],
            'timezone' => [$required, 'timezone'],
            'is_active' => [$partial ? 'sometimes' : 'nullable', 'boolean'],
        ];
    }
}
