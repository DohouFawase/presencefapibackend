<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\DepartmentResource;
use App\Models\Department;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use App\Services\Hr\HrAuditLogger;

class DepartmentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'in:active,inactive'],
        ]);

        return DepartmentResource::collection(Department::query()
            ->withCount('employees')
            ->when(filled($filters['search'] ?? null), fn ($query) => $query->where('name', 'like', '%'.$filters['search'].'%'))
            ->when(isset($filters['status']), fn ($query) => $query->where('is_active', $filters['status'] === 'active'))
            ->orderBy('name')
            ->paginate(20));
    }

    public function store(Request $request, HrAuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:departments,name'],
            'description' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $department = Department::create($data);
        $audit->record($request->user(), 'department_created', 'department', $department->uuid, null, null, ['name' => $department->name, 'description' => $department->description]);

        return DepartmentResource::make($department->loadCount('employees'))
            ->response()->setStatusCode(201);
    }

    public function show(Department $department): DepartmentResource
    {
        return DepartmentResource::make($department->loadCount('employees'));
    }

    public function update(Request $request, Department $department, HrAuditLogger $audit): DepartmentResource
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255', Rule::unique('departments', 'name')->ignore($department->uuid, 'uuid')],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $before = $department->only(array_keys($data));
        $department->update($data);
        $after = $department->only(array_keys($data));
        if ($before !== $after) {
            $audit->record($request->user(), 'department_updated', 'department', $department->uuid, null, $before, $after);
        }

        return DepartmentResource::make($department->refresh()->loadCount('employees'));
    }

    public function destroy(Request $request, Department $department, HrAuditLogger $audit): JsonResponse
    {
        if ($department->employees()->exists()) {
            return response()->json([
                'message' => 'Réaffectez les employés de ce département avant de le supprimer.',
            ], 409);
        }

        $audit->record($request->user(), 'department_deleted', 'department', $department->uuid, null, ['name' => $department->name]);
        $department->delete();

        return response()->json(status: 204);
    }
}
