<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Models\EmployeeCompensation;
use App\Models\User;
use App\Services\Reports\ExcelExportService;
use App\Services\Hr\HrAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PayrollController extends Controller
{
    public function compensationHistory(User $user): JsonResponse
    {
        abort_unless($user->role === 'employee', 404);

        return response()->json(['data' => $user->compensations()->orderByDesc('effective_from')->get()]);
    }

    public function setCompensation(Request $request, User $user, HrAuditLogger $audit): JsonResponse
    {
        abort_unless($user->role === 'employee', 404);
        $data = $request->validate([
            'monthly_amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_until' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
        ]);
        $previousCompensation = $user->compensations()
            ->whereDate('effective_from', '<=', $data['effective_from'])
            ->where(fn ($query) => $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $data['effective_from']))
            ->orderByDesc('effective_from')
            ->first();

        $compensation = DB::transaction(function () use ($data, $request, $user): EmployeeCompensation {
            $overlapping = $user->compensations()
                ->whereDate('effective_from', '<=', $data['effective_until'] ?? '9999-12-31')
                ->where(fn ($query) => $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $data['effective_from']))
                ->lockForUpdate()
                ->get();

            foreach ($overlapping as $existing) {
                if ($existing->effective_from->gte(Carbon::parse($data['effective_from']))) {
                    throw ValidationException::withMessages([
                        'effective_from' => ['La date d’effet chevauche une rémunération future déjà enregistrée.'],
                    ]);
                }

                $existing->update(['effective_until' => Carbon::parse($data['effective_from'])->subDay()->toDateString()]);
            }

            return EmployeeCompensation::create([
                ...$data,
                'employee_id' => $user->uuid,
                'created_by' => $request->user()->uuid,
            ]);
        });

        $audit->record($request->user(), 'salary_updated', 'employee_compensation', $compensation->uuid, $user, $previousCompensation ? [
            'monthly_amount' => $previousCompensation->monthly_amount,
            'currency' => $previousCompensation->currency,
            'effective_from' => $previousCompensation->effective_from?->toDateString(),
            'effective_until' => $previousCompensation->effective_until?->toDateString(),
        ] : null, [
            'monthly_amount' => $compensation->monthly_amount,
            'currency' => $compensation->currency,
            'effective_from' => $compensation->effective_from?->toDateString(),
            'effective_until' => $compensation->effective_until?->toDateString(),
        ]);

        return response()->json(['data' => $compensation], 201);
    }

    public function estimate(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'employee_id' => ['sometimes', 'uuid', 'exists:users,uuid'],
            'department_id' => ['sometimes', 'uuid', 'exists:departments,uuid'],
        ]);
        $monthStart = Carbon::createFromFormat('Y-m-d', $filters['month'].'-01')->startOfDay();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $employees = User::query()->where('role', 'employee')
            ->where('is_active', true)
            ->with(['department:uuid,name', 'compensations' => fn ($query) => $query
                ->whereDate('effective_from', '<=', $monthEnd->toDateString())
                ->where(fn ($q) => $q->whereNull('effective_until')->orWhereDate('effective_until', '>=', $monthStart->toDateString()))])
            ->when(isset($filters['employee_id']), fn ($query) => $query->where('uuid', $filters['employee_id']))
            ->when(isset($filters['department_id']), fn ($query) => $query->where('department_id', $filters['department_id']))
            ->orderBy('name')->orderBy('last_name')->get();

        $rows = $employees->map(function (User $employee) use ($monthStart, $monthEnd): array {
            $salary = $employee->compensations->first(fn (EmployeeCompensation $item): bool => $item->effective_from->lte($monthStart)
                && (! $item->effective_until || $item->effective_until->gte($monthEnd)));

            return [
                'employee_id' => $employee->uuid,
                'employee_name' => trim($employee->name.' '.$employee->last_name),
                'department' => $employee->department?->name,
                'monthly_gross' => $salary?->monthly_amount,
                'currency' => $salary?->currency,
                'net_amount' => null,
                'calculation_status' => $salary ? 'gross_only' : 'missing_compensation',
                'note' => $salary
                    ? 'Salaire mensuel brut fixe; aucune retenue ni règle de paie légale n’est appliquée.'
                    : 'Aucune rémunération active ne couvre tout le mois.',
            ];
        });

        return response()->json([
            'data' => [
                'period' => ['month' => $filters['month'], 'from' => $monthStart->toDateString(), 'to' => $monthEnd->toDateString()],
                'mode' => 'fixed_monthly_gross_no_deductions',
                'employees' => $rows,
                'summary' => ['employees_count' => $rows->count(), 'with_compensation' => $rows->where('calculation_status', 'gross_only')->count()],
            ],
        ]);
    }

    public function exportEstimate(Request $request, ExcelExportService $excel): JsonResponse|BinaryFileResponse
    {
        $response = $this->estimate($request);
        if ($response->getStatusCode() >= 400) {
            return $response;
        }

        $report = $response->getData(true)['data'];
        $rows = collect($report['employees'])->map(fn (array $employee): array => [
            $employee['employee_name'],
            $employee['department'] ?? '',
            $employee['monthly_gross'] ?? '',
            $employee['currency'] ?? '',
            $employee['calculation_status'],
            $employee['note'],
        ]);

        return $excel->download(
            "estimation-paie-{$report['period']['month']}.xlsx",
            'Estimation paie',
            ['Employé', 'Département', 'Salaire mensuel brut', 'Devise', 'État du calcul', 'Note'],
            $rows,
        );
    }
}
