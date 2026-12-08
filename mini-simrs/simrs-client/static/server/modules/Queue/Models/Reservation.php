<?php

namespace Modules\Queue\Models;

use Modules\His\Models\Patient;
use Modules\Hris\Models\DoctorSchedule;
use Modules\Hris\Models\Room;
use Modules\Hris\Models\StaffProfile;
use Modules\Hris\Models\Unit;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'reservation_code',
    'patient_id',
    'doctor_schedule_id',
    'unit_id',
    'doctor_id',
    'room_id',
    'reservation_date',
    'slot_time',
    'scheduled_at',
    'checkin_deadline_at',
    'status',
    'queue_id',
    'checked_in_at',
    'notes',
])]
class Reservation extends Model
{
    protected function casts(): array
    {
        return [
            'reservation_date' => 'date',
            'scheduled_at' => 'datetime',
            'checkin_deadline_at' => 'datetime',
            'checked_in_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function doctorSchedule(): BelongsTo
    {
        return $this->belongsTo(DoctorSchedule::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(StaffProfile::class, 'doctor_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function queue(): BelongsTo
    {
        return $this->belongsTo(Queue::class);
    }
}
