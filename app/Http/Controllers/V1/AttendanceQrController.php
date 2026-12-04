<?php

namespace App\Http\Controllers\V1;

use App\Exceptions\Attendance\AttendanceActionException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\StoreQrAttendanceRequest;
use App\Http\Resources\V1\AttendanceResource;
use App\Models\User;
use App\Repositories\Contracts\Attendance\AttendanceBadgeRepositoryInterface;
use App\Repositories\Contracts\Attendance\AttendanceKioskRepositoryInterface;
use App\Repositories\Contracts\Attendance\AttendanceRepositoryInterface;
use App\Services\Attendance\AttendanceNotificationService;
use Illuminate\Http\JsonResponse;

class AttendanceQrController extends Controller
{
    public function __construct(
        private readonly AttendanceRepositoryInterface $attendances,
        private readonly AttendanceBadgeRepositoryInterface $badges,
        private readonly AttendanceKioskRepositoryInterface $kiosks,
        private readonly AttendanceNotificationService $attendanceNotifications,
    ) {}

    public function checkIn(StoreQrAttendanceRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = $this->employeeFromBadge($validated['badge_token']);
        $workSite = $this->kiosks->findByToken($validated['kiosk_token']);

        if (! $user || ! $workSite) {
            return $this->invalidBadgeResponse();
        }

        try {
            $attendance = $this->attendances->checkIn($user, [
                'latitude' => $workSite->latitude,
                'longitude' => $workSite->longitude,
            ], $workSite);
        } catch (AttendanceActionException $exception) {
            return $this->errorResponse($exception);
        }

        $this->attendanceNotifications->notifyLateArrival($attendance);

        return AttendanceResource::make($attendance)
            ->additional([
                'message' => $attendance->isLateArrival()
                    ? 'Présence enregistrée. Arrivée en retard après '.$attendance->lateThresholdTime().'.'
                    : 'Pointage d’arrivée enregistré.',
                'employee' => [
                    'name' => $user->name,
                    'last_name' => $user->last_name,
                ],
            ])
            ->response()
            ->setStatusCode(201);
    }

    public function checkOut(StoreQrAttendanceRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = $this->employeeFromBadge($validated['badge_token']);
        $workSite = $this->kiosks->findByToken($validated['kiosk_token']);

        if (! $user || ! $workSite) {
            return $this->invalidBadgeResponse();
        }

        try {
            $attendance = $this->attendances->checkOut($user, [
                'latitude' => $workSite->latitude,
                'longitude' => $workSite->longitude,
            ], $workSite);
        } catch (AttendanceActionException $exception) {
            return $this->errorResponse($exception);
        }

        return AttendanceResource::make($attendance)
            ->additional([
                'message' => 'Pointage de départ enregistré.',
                'employee' => [
                    'name' => $user->name,
                    'last_name' => $user->last_name,
                ],
            ])
            ->response();
    }

    private function employeeFromBadge(string $token): ?User
    {
        $user = $this->badges->findByToken($token);

        return $user?->role === 'employee' && $user->is_active ? $user : null;
    }

    private function invalidBadgeResponse(): JsonResponse
    {
        return response()->json(['message' => 'Badge QR ou borne invalide ou révoqué.'], 401);
    }

    private function errorResponse(AttendanceActionException $exception): JsonResponse
    {
        return response()->json([
            'message' => $exception->getMessage(),
            ...($exception->errorCode ? ['code' => $exception->errorCode] : []),
            ...$exception->details,
        ], $exception->statusCode);
    }
}
