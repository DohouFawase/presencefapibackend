<?php

namespace App\Http\Controllers\V1;

use App\Exceptions\Attendance\AttendanceActionException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\StoreAttendanceRequest;
use App\Http\Resources\V1\AttendanceResource;
use App\Repositories\Contracts\Attendance\AttendanceRepositoryInterface;
use App\Services\Attendance\AttendanceNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceRepositoryInterface $attendances,
        private readonly AttendanceNotificationService $attendanceNotifications,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return AttendanceResource::collection($this->attendances->paginateForUser($request->user()));
    }

    public function checkIn(StoreAttendanceRequest $request): JsonResponse
    {
        try {
            $attendance = $this->attendances->checkIn(
                $request->user(),
                $request->validated(),
            );
        } catch (AttendanceActionException $exception) {
            return $this->errorResponse($exception);
        }

        $this->attendanceNotifications->notifyLateArrival($attendance);

        return AttendanceResource::make($attendance)
            ->additional([
                'message' => $attendance->isLateArrival()
                    ? 'Présence enregistrée. Arrivée en retard après '.$attendance->lateThresholdTime().'.'
                    : 'Pointage d’arrivée enregistré.',
            ])
            ->response()
            ->setStatusCode(201);
    }

    public function checkOut(StoreAttendanceRequest $request): JsonResponse
    {
        try {
            $attendance = $this->attendances->checkOut(
                $request->user(),
                $request->validated(),
            );
        } catch (AttendanceActionException $exception) {
            return $this->errorResponse($exception);
        }

        return AttendanceResource::make($attendance)
            ->additional(['message' => 'Pointage de départ enregistré.'])
            ->response();
    }

    public function adminIndex(Request $request): AnonymousResourceCollection|JsonResponse
    {
        $filters = $request->validate([
            'user_id' => ['sometimes', 'uuid', 'exists:users,uuid'],
            'work_site_id' => ['sometimes', 'uuid', 'exists:work_sites,uuid'],
            'date' => ['sometimes', 'date'],
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date'],
        ]);

        if (isset($filters['from'], $filters['to']) && $filters['to'] < $filters['from']) {
            return response()->json([
                'message' => 'La date de fin doit être postérieure ou égale à la date de début.',
                'errors' => ['to' => ['La date de fin doit être postérieure ou égale à la date de début.']],
            ], 422);
        }

        return AttendanceResource::collection($this->attendances->paginateForAdministration($filters));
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
