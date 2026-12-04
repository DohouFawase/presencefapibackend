<?php

namespace App\Services\Attendance;

use App\Exceptions\Attendance\BadgeEmailDeliveryException;
use App\Mail\EmployeeAttendanceBadgeMail;
use App\Models\User;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Facades\Mail;
use Throwable;

class AttendanceBadgeEmailService
{
    public function isConfigured(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array'], true);
    }

    public function send(User $employee, string $badgeToken, ?string $initialPassword = null): void
    {
        try {
            $qrCode = QrCode::create($badgeToken)
                ->setErrorCorrectionLevel(ErrorCorrectionLevel::High)
                ->setSize(320)
                ->setMargin(16);
            $qrCodePng = (new PngWriter)->write($qrCode)->getString();

            Mail::to($employee->email)->send(
                new EmployeeAttendanceBadgeMail($employee, $qrCodePng, $initialPassword),
            );
        } catch (Throwable $exception) {
            throw new BadgeEmailDeliveryException(
                'The employee badge email could not be generated or sent.',
                previous: $exception,
            );
        }
    }
}
