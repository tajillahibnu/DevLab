<?php

namespace Modules\Academic\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Hris\Models\StaffProfile;

class StudentAssessment extends Model
{
    protected $fillable = [
        'assessment_code',
        'student_id',
        'classroom_id',
        'subject_id',
        'academic_year_id',
        'teacher_staff_id',
        'assessment_type',
        'score',
        'predicate',
        'teacher_note',
        'is_finalized',
        'finalized_at',
    ];

    protected function casts(): array
    {
        return [
            'score' => 'decimal:2',
            'is_finalized' => 'boolean',
            'finalized_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(StaffProfile::class, 'teacher_staff_id');
    }
}
