<?php

namespace App\Exceptions\Attendance;

use RuntimeException;

class AttendanceActionException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode,
        public readonly ?string $errorCode = null,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }
}
