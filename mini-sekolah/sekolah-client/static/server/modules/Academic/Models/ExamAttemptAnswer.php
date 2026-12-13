<?php

namespace Modules\Academic\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamAttemptAnswer extends Model
{
    protected $fillable = [
        'exam_attempt_id',
        'exam_question_item_id',
        'question_id',
        'display_order',
        'shuffled_options',
        'answer_payload',
        'is_locked',
        'is_correct',
        'earned_points',
        'max_points',
        'teacher_score',
        'teacher_comment',
        'answered_at',
        'expired_at',
    ];

    protected function casts(): array
    {
        return [
            'shuffled_options' => 'array',
            'answer_payload' => 'array',
            'is_locked' => 'boolean',
            'is_correct' => 'boolean',
            'earned_points' => 'decimal:2',
            'max_points' => 'decimal:2',
            'teacher_score' => 'decimal:2',
            'answered_at' => 'datetime',
            'expired_at' => 'datetime',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(ExamAttempt::class, 'exam_attempt_id');
    }

    public function examItem(): BelongsTo
    {
        return $this->belongsTo(ExamQuestionItem::class, 'exam_question_item_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(QuestionBank::class, 'question_id');
    }
}
