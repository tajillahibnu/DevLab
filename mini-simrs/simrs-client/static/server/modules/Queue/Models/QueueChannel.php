<?php

namespace Modules\Queue\Models;

use Modules\Hris\Models\Unit;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['code', 'name', 'category', 'prefix', 'unit_id', 'requires_identity', 'requires_doctor_schedule', 'is_active'])]
class QueueChannel extends Model
{
    protected function casts(): array
    {
        return [
            'requires_identity' => 'boolean',
            'requires_doctor_schedule' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
