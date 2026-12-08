<?php

namespace Modules\Pharmacy\Models;

use App\Models\User;
use Modules\His\Models\Encounter;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'prescription_no',
    'encounter_id',
    'doctor_id',
    'status',
    'verification_checklist',
    'verified_by',
    'verified_at',
    'embalase_fee_idr',
    'notes',
    'dispensed_by',
    'dispensed_at',
])]
class Prescription extends Model
{
    protected function casts(): array
    {
        return [
            'verification_checklist' => 'array',
            'verified_at' => 'datetime',
            'embalase_fee_idr' => 'integer',
            'dispensed_at' => 'datetime',
        ];
    }

    public function encounter(): BelongsTo
    {
        return $this->belongsTo(Encounter::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PrescriptionItem::class);
    }
}
