<?php

namespace Modules\Audit\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Modules\Audit\Models\AuditLog;

class AuditService
{
    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function record(
        ?User $actor,
        string $action,
        string $targetType,
        ?int $targetId,
        string $summary,
        ?array $metadata = null,
        ?Request $request = null,
    ): AuditLog {
        return AuditLog::create([
            'user_id' => $actor?->id,
            'user_role' => $actor?->role,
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
