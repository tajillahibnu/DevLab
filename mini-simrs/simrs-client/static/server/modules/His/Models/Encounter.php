<?php

namespace Modules\His\Models;

use Modules\Billing\Models\Invoice;
use Modules\Hris\Models\DoctorSchedule;
use Modules\Hris\Models\Room;
use Modules\Hris\Models\StaffProfile;
use Modules\Hris\Models\Unit;
use Modules\Pharmacy\Models\Prescription;
use Modules\Queue\Models\Queue;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'encounter_no',
    'patient_id',
    'unit_id',
    'doctor_id',
    'doctor_schedule_id',
    'room_id',
    'queue_id',
    'status',
    'chief_complaint',
    'registered_at',
    'completed_at',
    'balance_deducted_at',
])]
class Encounter extends Model
{
    protected function casts(): array
    {
        return [
            'registered_at' => 'datetime',
            'completed_at' => 'datetime',
            'balance_deducted_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(StaffProfile::class, 'doctor_id');
    }

    public function doctorSchedule(): BelongsTo
    {
        return $this->belongsTo(DoctorSchedule::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function initialAssessment(): HasOne
    {
        return $this->hasOne(InitialAssessment::class);
    }

    public function queue(): BelongsTo
    {
        return $this->belongsTo(Queue::class);
    }

    public function soapNote(): HasOne
    {
        return $this->hasOne(SoapNote::class);
    }

    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(EncounterService::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }
}
