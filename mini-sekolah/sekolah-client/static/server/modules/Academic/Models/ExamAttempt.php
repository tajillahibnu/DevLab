<?php

namespace Modules\Academic\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamAttempt extends Model
{
    protected $fillable = [
        'attempt_code',
        'online_exam_id',
        'student_id',
        'participant_name',
        'submitted_nisn',
        'storage_mode',
        'current_question_order',
        'question_started_at',
        'started_at',
        'submitted_at',
        'duration_seconds',
        'answers',
        'objective_score',
        'manual_score',
        'score',
        'correct_count',
        'total_questions',
        'essay_pending_count',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
            'question_started_at' => 'datetime',
            'answers' => 'array',
            'objective_score' => 'decimal:2',
            'manual_score' => 'decimal:2',
            'score' => 'decimal:2',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(OnlineExam::class, 'online_exam_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function itemAnswers(): HasMany
    {
        return $this->hasMany(ExamAttemptAnswer::class)->orderBy('display_order')->orderBy('id');
    }
}
