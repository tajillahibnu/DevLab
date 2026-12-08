<?php

namespace Modules\Queue\Models;

use Modules\His\Models\Patient;
use Modules\Hris\Models\Room;
use Modules\Hris\Models\StaffProfile;
use Modules\Hris\Models\Unit;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'queue_date',
    'unit_id',
    'queue_channel_id',
    'patient_id',
    'doctor_schedule_id',
    'doctor_id',
    'room_id',
    'sequence_no',
    'queue_number',
    'status',
    'source',
    'called_at',
])]
class Queue extends Model
{
    protected function casts(): array
    {
        return [
            'queue_date' => 'date',
            'sequence_no' => 'integer',
            'called_at' => 'datetime',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(QueueChannel::class, 'queue_channel_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(StaffProfile::class, 'doctor_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
