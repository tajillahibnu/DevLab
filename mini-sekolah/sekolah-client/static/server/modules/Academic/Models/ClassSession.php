<?php

namespace Modules\Academic\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Hris\Models\StaffProfile;

class ClassSession extends Model
{
    protected $fillable = [
        'session_code',
        'classroom_id',
        'subject_id',
        'teacher_staff_id',
        'academic_year_id',
        'session_date',
        'topic',
        'notes',
        'status',
        'attendance_summary',
        'finalized_at',
    ];

    protected function casts(): array
    {
        return [
            'session_date' => 'date',
            'attendance_summary' => 'array',
            'finalized_at' => 'datetime',
        ];
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(StaffProfile::class, 'teacher_staff_id');
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }
}
