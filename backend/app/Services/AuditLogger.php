<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;

class AuditLogger
{
    public function record(
        int $teamId,
        ?User $user,
        string $type,
        int $id,
        string $action,
        array $changes = [],
    ): void {
        AuditLog::create([
            'team_id' => $teamId,
            'user_id' => $user?->id,
            'auditable_type' => $type,
            'auditable_id' => $id,
            'action' => $action,
            'changes' => $changes === [] ? null : $changes,
            'created_at' => now(),
        ]);
    }
}

