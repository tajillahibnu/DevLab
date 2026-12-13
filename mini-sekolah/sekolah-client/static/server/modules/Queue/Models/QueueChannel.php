<?php

namespace Modules\Queue\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Hris\Models\Unit;

class QueueChannel extends Model
{
    protected $fillable = [
        'code',
        'name',
        'category',
        'prefix',
        'unit_id',
        'requires_student_verification',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'requires_student_verification' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
