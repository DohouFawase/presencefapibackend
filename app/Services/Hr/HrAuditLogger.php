<?php

namespace App\Services\Hr;

use App\Models\HrAuditLog;
use App\Models\User;

class HrAuditLogger
{
    public function record(
        ?User $actor,
        string $action,
        string $entityType,
        ?string $entityId = null,
        ?User $employee = null,
        ?array $before = null,
        ?array $after = null,
    ): HrAuditLog {
        return HrAuditLog::query()->create([
            'actor_id' => $actor?->uuid,
            'employee_id' => $employee?->uuid,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'before' => $before,
            'after' => $after,
        ]);
    }
}
