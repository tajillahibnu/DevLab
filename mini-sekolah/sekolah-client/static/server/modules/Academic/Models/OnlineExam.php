<?php

namespace Modules\Academic\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OnlineExam extends Model
{
    protected $fillable = [
        'exam_code',
        'title',
        'target_level',
        'grade_label',
        'subject_id',
        'classroom_id',
        'academic_year_id',
        'assessment_type',
        'timing_mode',
        'duration_minutes',
        'default_question_seconds',
        'shuffle_questions',
        'shuffle_options',
        'allow_anonymous_nisn',
        'token_code',
        'starts_at',
        'ends_at',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
            'shuffle_questions' => 'boolean',
            'shuffle_options' => 'boolean',
            'allow_anonymous_nisn' => 'boolean',
        ];
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ExamQuestionItem::class)->orderBy('order_num')->orderBy('id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(ExamAttempt::class)->orderByDesc('id');
    }
}
