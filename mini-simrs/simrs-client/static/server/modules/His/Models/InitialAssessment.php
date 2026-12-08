<?php

namespace Modules\His\Models;

use App\Models\User;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'encounter_id',
    'assessed_by',
    'height_cm',
    'weight_kg',
    'bmi',
    'systolic_bp',
    'diastolic_bp',
    'heart_rate',
    'temperature_c',
    'respiratory_rate',
    'spo2',
    'pain_scale',
    'allergies',
    'chief_complaint',
    'nursing_notes',
    'assessed_at',
])]
class InitialAssessment extends Model
{
    protected function casts(): array
    {
        return [
            'height_cm' => 'float',
            'weight_kg' => 'float',
            'bmi' => 'float',
            'systolic_bp' => 'integer',
            'diastolic_bp' => 'integer',
            'heart_rate' => 'integer',
            'temperature_c' => 'float',
            'respiratory_rate' => 'integer',
            'spo2' => 'integer',
            'pain_scale' => 'integer',
            'assessed_at' => 'datetime',
        ];
    }

    public function encounter(): BelongsTo
    {
        return $this->belongsTo(Encounter::class);
    }

    public function assessor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assessed_by');
    }
}
