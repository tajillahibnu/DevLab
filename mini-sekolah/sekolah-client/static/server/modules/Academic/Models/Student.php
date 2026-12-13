<?php

namespace Modules\Academic\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Billing\Models\FundingSource;

class Student extends Model
{
    protected $fillable = [
        'nisn',
        'nis',
        'nik',
        'name',
        'birth_date',
        'gender',
        'grade_level',
        'guardian_name',
        'guardian_phone',
        'address',
        'funding_source_id',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
        ];
    }

    public function fundingSource(): BelongsTo
    {
        return $this->belongsTo(FundingSource::class, 'funding_source_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class)->orderByDesc('id');
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(StudentAssessment::class)->orderByDesc('id');
    }

    public function counselingNotes(): HasMany
    {
        return $this->hasMany(CounselingNote::class)->orderByDesc('id');
    }
}
