<?php

namespace Modules\Academic\Services;

use App\Models\User;
use Modules\Academic\Models\AcademicAuditLog;

class AcademicAuditService
{
    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function record(?User $actor, string $action, string $targetType, ?int $targetId, string $summary, ?array $metadata = null): AcademicAuditLog
    {
        return AcademicAuditLog::create([
            'user_id' => $actor?->id,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'summary' => $summary,
            'metadata' => $metadata,
            'created_at' => now(),
        ]);
    }
}
