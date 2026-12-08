<?php

namespace Modules\Audit\Services;

use Modules\Audit\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class AuditService
{
    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function record(
        ?User $user,
        string $action,
        string $targetType,
        ?int $targetId,
        string $summary,
        ?array $metadata = null,
        ?Request $request = null,
    ): AuditLog {
        return AuditLog::create([
            'user_id' => $user?->id,
            'user_role' => $user?->role,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'summary' => $summary,
            'metadata' => $metadata,
            'ip_address' => $request?->ip(),
            'created_at' => now(),
        ]);
    }
}
