<?php

namespace App\Http\Controllers\V1;

use App\Http\Controllers\Controller;
use App\Models\WorkSite;
use App\Repositories\Contracts\Attendance\AttendanceKioskRepositoryInterface;
use Illuminate\Http\JsonResponse;

class AttendanceKioskController extends Controller
{
    public function __construct(private readonly AttendanceKioskRepositoryInterface $kiosks) {}

    public function issue(WorkSite $workSite): JsonResponse
    {
        $token = $this->kiosks->issueFor($workSite);

        return response()->json([
            'message' => 'Clé de borne créée. Elle ne sera plus affichée après cette réponse.',
            'kiosk_token' => $token,
        ], 201);
    }

    public function revoke(WorkSite $workSite): JsonResponse
    {
        $this->kiosks->revokeFor($workSite);

        return response()->json(['message' => 'Clé de borne révoquée.']);
    }
}
