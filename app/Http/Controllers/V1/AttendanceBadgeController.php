<?php

namespace App\Http\Controllers\V1;

use App\Exceptions\Attendance\BadgeEmailDeliveryException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Repositories\Contracts\Attendance\AttendanceBadgeRepositoryInterface;
use App\Services\Attendance\AttendanceBadgeEmailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AttendanceBadgeController extends Controller
{
    public function __construct(
        private readonly AttendanceBadgeRepositoryInterface $badges,
        private readonly AttendanceBadgeEmailService $badgeEmail,
    ) {}

    public function issue(User $user): JsonResponse
    {
        if ($user->role !== 'employee') {
            return response()->json(['message' => 'Un badge QR ne peut être émis que pour un employé.'], 422);
        }

        if (! $user->is_active) {
            return response()->json(['message' => 'Réactivez cet employé avant d’émettre un badge QR.'], 409);
        }

        if (! $this->badgeEmail->isConfigured()) {
            return response()->json([
                'message' => 'Configurez un serveur SMTP avant d’émettre et d’envoyer la carte QR.',
            ], 503);
        }

        try {
            $token = DB::transaction(function () use ($user): string {
                $token = $this->badges->issueFor($user);
                $this->badgeEmail->send($user, $token);

                return $token;
            });
        } catch (BadgeEmailDeliveryException $exception) {
            Log::error('Employee QR badge email could not be sent.', [
                'employee_uuid' => $user->uuid,
                'exception' => $exception,
            ]);

            return response()->json([
                'message' => 'La carte QR n’a pas pu être envoyée. Vérifiez la configuration e-mail, puis réessayez.',
            ], 503);
        }

        return response()->json([
            'message' => 'Carte QR créée et envoyée par e-mail. Le code ne sera plus affiché après cette réponse.',
            'badge_qr_payload' => $token,
        ], 201);
    }

    public function revoke(User $user): JsonResponse
    {
        if ($user->role !== 'employee') {
            return response()->json(['message' => 'Un badge QR ne peut être révoqué que pour un employé.'], 422);
        }

        $this->badges->revokeFor($user);

        return response()->json(['message' => 'Badge QR révoqué.']);
    }
}
