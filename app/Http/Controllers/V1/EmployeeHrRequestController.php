<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\EmployeeHrRequestResource;
use App\Models\EmployeeCompensation;
use App\Models\EmployeeHrRequest;
use App\Models\User;
use App\Notifications\HrRequestReviewedNotification;
use App\Notifications\HrRequestSubmittedNotification;
use App\Services\Hr\HrAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmployeeHrRequestController extends Controller
{
    public function mine(Request $request)
    {
        return EmployeeHrRequestResource::collection($request->user()->hrRequests()->with('reviewer:uuid,name,last_name')->latest()->paginate(20));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->role === 'employee', 403);
        $data = $request->validate([
            'type' => ['required', Rule::in(['resignation', 'salary_increase', 'other'])],
            'reason' => ['required', 'string', 'min:20', 'max:5000'],
            'requested_effective_date' => ['nullable', 'date_format:Y-m-d', 'after:today'],
            'requested_monthly_amount' => ['nullable', 'numeric', 'gt:0', 'max:999999999999'],
        ]);
        if (in_array($data['type'], ['resignation', 'salary_increase'], true) && empty($data['requested_effective_date'])) {
            throw ValidationException::withMessages(['requested_effective_date' => ['Indiquez la date souhaitée.']]);
        }
        if ($data['type'] === 'salary_increase' && empty($data['requested_monthly_amount'])) {
            throw ValidationException::withMessages(['requested_monthly_amount' => ['Indiquez le nouveau salaire mensuel souhaité.']]);
        }
        if ($data['type'] !== 'salary_increase') {
            $data['requested_monthly_amount'] = null;
        }
        $hasPendingRequest = EmployeeHrRequest::query()
            ->where('employee_id', $request->user()->uuid)
            ->where('type', $data['type'])
            ->where('status', 'pending')
            ->exists();
        if ($hasPendingRequest) {
            return response()->json(['message' => 'Vous avez déjà une demande de ce type en attente de traitement.'], 409);
        }

        $hrRequest = EmployeeHrRequest::query()->create([
            ...$data,
            'employee_id' => $request->user()->uuid,
            'status' => 'pending',
        ])->load('employee:uuid,name,last_name,email');

        User::query()->whereIn('role', ['admin', 'hr'])->where('is_active', true)->get()
            ->each(fn (User $recipient) => $recipient->notify(new HrRequestSubmittedNotification($hrRequest)));

        return EmployeeHrRequestResource::make($hrRequest)
            ->additional(['message' => 'Votre demande a été transmise au service RH.'])
            ->response()->setStatusCode(201);
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected'])],
            'type' => ['sometimes', Rule::in(['resignation', 'salary_increase', 'other'])],
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        return EmployeeHrRequestResource::collection(EmployeeHrRequest::query()
            ->with(['employee:uuid,name,last_name,email,department_id', 'employee.department:uuid,name', 'reviewer:uuid,name,last_name'])
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(isset($filters['type']), fn ($query) => $query->where('type', $filters['type']))
            ->when(filled($filters['search'] ?? null), fn ($query) => $query->whereHas('employee', fn ($employee) => $employee
                ->where('name', 'like', '%'.$filters['search'].'%')
                ->orWhere('last_name', 'like', '%'.$filters['search'].'%')
                ->orWhere('email', 'like', '%'.$filters['search'].'%')))
            ->latest()->paginate(30));
    }

    public function review(Request $request, EmployeeHrRequest $hrRequest, HrAuditLogger $audit): JsonResponse
    {
        $isSalaryIncrease = $hrRequest->type === 'salary_increase';
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
            'review_response' => ['required', 'string', 'min:5', 'max:2000'],
            'approved_monthly_amount' => [$isSalaryIncrease && $request->input('status') === 'approved' ? 'required' : 'nullable', 'numeric', 'gt:0', 'max:999999999999'],
            'approved_effective_date' => [$request->input('status') === 'approved' && $hrRequest->requested_effective_date ? 'required' : 'nullable', 'date_format:Y-m-d', 'after:today'],
        ]);
        if ($hrRequest->status !== 'pending') {
            return response()->json(['message' => 'Cette demande a déjà été examinée.'], 409);
        }

        $before = ['status' => $hrRequest->status];
        $hrRequest = DB::transaction(function () use ($request, $hrRequest, $data, $isSalaryIncrease): EmployeeHrRequest {
            $locked = EmployeeHrRequest::query()->lockForUpdate()->findOrFail($hrRequest->uuid);
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['status' => ['Cette demande a déjà été examinée.']]);
            }

            $effectiveDate = $data['approved_effective_date'] ?? $locked->requested_effective_date?->toDateString();
            $approvedAmount = $isSalaryIncrease && $data['status'] === 'approved'
                ? (string) ($data['approved_monthly_amount'] ?? $locked->requested_monthly_amount)
                : null;

            if ($isSalaryIncrease && $data['status'] === 'approved') {
                $this->applyApprovedCompensation($locked->employee_id, $approvedAmount, $effectiveDate, $request->user()->uuid);
            }

            $locked->update([
                'status' => $data['status'],
                'review_response' => trim($data['review_response']),
                'approved_monthly_amount' => $approvedAmount,
                'approved_effective_date' => $data['status'] === 'approved' ? $effectiveDate : null,
                'reviewed_by' => $request->user()->uuid,
                'reviewed_at' => now(),
            ]);

            return $locked->fresh(['employee', 'reviewer']);
        });

        $hrRequest->employee->notify(new HrRequestReviewedNotification($hrRequest));
        $audit->record($request->user(), 'employee_hr_request_reviewed', 'employee_hr_request', $hrRequest->uuid, $hrRequest->employee, $before, [
            'type' => $hrRequest->type,
            'status' => $hrRequest->status,
            'review_response' => $hrRequest->review_response,
            'approved_monthly_amount' => $hrRequest->approved_monthly_amount,
            'approved_effective_date' => $hrRequest->approved_effective_date?->toDateString(),
        ]);

        return response()->json(['data' => new EmployeeHrRequestResource($hrRequest)]);
    }

    private function applyApprovedCompensation(string $employeeId, string $amount, string $effectiveDate, string $actorId): void
    {
        $effective = Carbon::parse($effectiveDate)->startOfDay();
        $overlapping = EmployeeCompensation::query()
            ->where('employee_id', $employeeId)
            ->whereDate('effective_from', '<=', $effective->toDateString())
            ->where(fn ($query) => $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $effective->toDateString()))
            ->lockForUpdate()->get();

        if ($overlapping->contains(fn (EmployeeCompensation $item) => $item->effective_from->gte($effective))) {
            throw ValidationException::withMessages(['approved_effective_date' => ['La date chevauche une rémunération future déjà enregistrée.']]);
        }

        $current = $overlapping->sortByDesc('effective_from')->first();
        if (! $current) {
            throw ValidationException::withMessages(['approved_monthly_amount' => ['Aucune rémunération active à remplacer. Enregistrez d’abord un salaire de référence.']]);
        }

        $currency = $current->currency;
        $current->update(['effective_until' => $effective->copy()->subDay()->toDateString()]);
        EmployeeCompensation::query()->create([
            'employee_id' => $employeeId,
            'created_by' => $actorId,
            'monthly_amount' => $amount,
            'currency' => $currency,
            'effective_from' => $effective->toDateString(),
            'effective_until' => null,
        ]);
    }
}
