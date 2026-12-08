<?php

namespace Modules\His\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'user_role', 'action', 'target_type', 'target_id', 'summary', 'metadata', 'ip_address', 'created_at'])]
class ClinicalAuditLog extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
