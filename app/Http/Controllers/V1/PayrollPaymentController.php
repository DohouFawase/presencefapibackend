<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\PayrollPaymentResource;
use App\Models\EmployeeCompensation;
use App\Models\PayrollPayment;
use App\Models\User;
use App\Notifications\PayrollDelayNotification;
use App\Notifications\PayrollPaidNotification;
use App\Notifications\PayrollScheduledNotification;
use App\Services\Hr\HrAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayrollPaymentController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'department_id' => ['sometimes', 'uuid', 'exists:departments,uuid'],
            'status' => ['sometimes', 'in:scheduled,delayed,paid'],
        ]);

        return PayrollPaymentResource::collection(PayrollPayment::query()
            ->with(['employee:uuid,name,last_name,department_id', 'employee.department:uuid,name', 'creator:uuid,name,last_name', 'approver:uuid,name,last_name'])
            ->where('period', $filters['month'])
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(isset($filters['department_id']), fn ($query) => $query->whereHas('employee', fn ($employee) => $employee->where('department_id', $filters['department_id'])))
            ->orderBy('status')->orderBy('expected_on')->paginate(50));
    }

    public function generate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'scheduled_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);
        $monthStart = Carbon::createFromFormat('Y-m-d', $data['month'].'-01')->startOfDay();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $compensations = EmployeeCompensation::query()
            ->with('employee:uuid,name,last_name,is_active')
            ->whereDate('effective_from', '<=', $monthStart->toDateString())
            ->where(fn ($query) => $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $monthEnd->toDateString()))
            ->whereHas('employee', fn ($query) => $query->where('role', 'employee')->where('is_active', true))
            ->get();

        $created = 0;
        $existing = 0;
        foreach ($compensations as $compensation) {
            $payment = PayrollPayment::query()->firstOrCreate(
                ['employee_id' => $compensation->employee_id, 'period' => $data['month']],
                [
                    'created_by' => $request->user()->uuid,
                    'amount' => $compensation->monthly_amount,
                    'currency' => $compensation->currency,
                    'scheduled_on' => $data['scheduled_on'],
                    'expected_on' => $data['scheduled_on'],
                    'status' => 'scheduled',
                    'approval_status' => 'pending',
                ],
            );
            $payment->wasRecentlyCreated ? $created++ : $existing++;
        }

        return response()->json([
            'data' => [
                'month' => $data['month'],
                'scheduled_on' => $data['scheduled_on'],
                'created' => $created,
                'already_existing' => $existing,
                'missing_salary' => max(0, User::query()->where('role', 'employee')->where('is_active', true)->count() - $compensations->count()),
            ],
        ], $created > 0 ? 201 : 200);
    }

    public function mine(Request $request)
    {
        return PayrollPaymentResource::collection($request->user()->payrollPayments()->latest('period')->paginate(20));
    }

    public function delay(Request $request, PayrollPayment $payment, HrAuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'expected_on' => ['required', 'date_format:Y-m-d', 'after:today'],
            'employee_message' => ['required', 'string', 'min:10', 'max:1500'],
            'internal_reason' => ['required', 'string', 'min:3', 'max:2000'],
        ]);
        abort_if($payment->status === 'paid', 422, 'Un paiement déjà marqué comme effectué ne peut pas être reporté.');
        if (Carbon::parse($data['expected_on'])->lte($payment->scheduled_on)) {
            throw ValidationException::withMessages(['expected_on' => ['La nouvelle date doit être après la date de paiement prévue.']]);
        }

        $before = ['status' => $payment->status, 'approval_status' => $payment->approval_status, 'expected_on' => $payment->expected_on?->toDateString()];
        DB::transaction(function () use ($payment, $data, $request): void {
            $locked = PayrollPayment::query()->lockForUpdate()->findOrFail($payment->uuid);
            abort_if($locked->status === 'paid', 422, 'Un paiement déjà effectué ne peut pas être reporté.');
            $locked->update([
                'status' => 'delayed',
                'approval_status' => 'pending',
                'approved_by' => null,
                'approved_at' => null,
                'expected_on' => $data['expected_on'],
                'employee_message' => trim($data['employee_message']),
                'internal_reason' => trim($data['internal_reason']),
                'delay_notified_at' => now(),
            ]);
        });
        $payment->refresh()->load('employee');
        $payment->employee->notify(new PayrollDelayNotification($payment));
        $audit->record($request->user(), 'payroll_payment_delayed', 'payroll_payment', $payment->uuid, $payment->employee, $before, [
            'status' => $payment->status,
            'approval_status' => $payment->approval_status,
            'expected_on' => $payment->expected_on?->toDateString(),
            'employee_message' => $payment->employee_message,
            'internal_reason' => '[chiffrée; réservée au RH et à l’administration]',
        ]);

        return response()->json(['data' => new PayrollPaymentResource($payment->load('employee.department'))]);
    }

    public function approve(Request $request, PayrollPayment $payment, HrAuditLogger $audit): JsonResponse
    {
        $beforeStatus = $payment->approval_status;
        $payment = DB::transaction(function () use ($payment, $request): PayrollPayment {
            $locked = PayrollPayment::query()->lockForUpdate()->findOrFail($payment->uuid);
            abort_if($locked->status === 'paid', 422, 'Un paiement déjà effectué ne peut plus être approuvé.');
            abort_if($locked->approval_status === 'approved', 422, 'Ce paiement est déjà approuvé.');
            abort_if($locked->created_by === $request->user()->uuid, 403, 'Une autre personne doit approuver cette paie.');

            $locked->update([
                'approval_status' => 'approved',
                'approved_by' => $request->user()->uuid,
                'approved_at' => now(),
            ]);

            return $locked->fresh(['employee']);
        });

        $payment->employee->notify(new PayrollScheduledNotification($payment));
        $audit->record($request->user(), 'payroll_payment_approved', 'payroll_payment', $payment->uuid, $payment->employee, ['approval_status' => $beforeStatus], [
            'approval_status' => 'approved',
            'approved_at' => $payment->approved_at?->toIso8601String(),
        ]);

        return response()->json(['data' => new PayrollPaymentResource($payment->load(['employee.department', 'creator', 'approver']))]);
    }

    public function markPaid(Request $request, PayrollPayment $payment, HrAuditLogger $audit): JsonResponse
    {
        $beforeStatus = $payment->status;
        $payment = DB::transaction(function () use ($payment): PayrollPayment {
            $locked = PayrollPayment::query()->lockForUpdate()->findOrFail($payment->uuid);
            abort_if($locked->status === 'paid', 422, 'Ce paiement est déjà marqué comme effectué.');
            abort_if($locked->approval_status !== 'approved', 422, 'Une seconde personne doit approuver ce paiement avant sa confirmation.');
            $locked->update(['status' => 'paid', 'paid_at' => now()]);

            return $locked->fresh();
        });
        $before = ['status' => $beforeStatus];
        $payment->employee->notify(new PayrollPaidNotification($payment));
        $audit->record($request->user(), 'payroll_payment_marked_paid', 'payroll_payment', $payment->uuid, $payment->employee, $before, ['status' => 'paid', 'paid_at' => $payment->paid_at?->toIso8601String()]);

        return response()->json(['data' => new PayrollPaymentResource($payment->load('employee.department'))]);
    }
}
