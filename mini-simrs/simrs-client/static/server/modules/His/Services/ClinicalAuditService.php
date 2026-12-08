<?php

namespace Modules\His\Services;

use Modules\His\Models\ClinicalAuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class ClinicalAuditService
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
    ): ClinicalAuditLog {
        return ClinicalAuditLog::create([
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
