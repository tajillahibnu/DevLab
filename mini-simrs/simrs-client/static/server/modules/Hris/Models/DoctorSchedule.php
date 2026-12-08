<?php

namespace Modules\Hris\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'staff_id',
    'unit_id',
    'room_id',
    'shift_id',
    'day_of_week',
    'start_time',
    'end_time',
    'quota_per_session',
    'reservation_quota',
    'walkin_quota',
    'reservation_grace_minutes',
    'is_active',
])]
class DoctorSchedule extends Model
{
    protected function casts(): array
    {
        return [
            'day_of_week' => 'integer',
            'quota_per_session' => 'integer',
            'reservation_quota' => 'integer',
            'walkin_quota' => 'integer',
            'reservation_grace_minutes' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffProfile::class, 'staff_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }
}
