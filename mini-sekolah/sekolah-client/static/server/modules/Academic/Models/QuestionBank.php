<?php

namespace Modules\Academic\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuestionBank extends Model
{
    protected $fillable = [
        'question_code',
        'subject_id',
        'target_level',
        'question_type',
        'illustration_key',
        'stimulus_title',
        'stimulus_story',
        'question_text',
        'payload',
        'answer_key',
        'default_points',
        'default_seconds',
        'friendly_tip',
        'is_active',
        'created_by_user_id',
    ];

    protected $hidden = ['answer_key'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'answer_key' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function examItems(): HasMany
    {
        return $this->hasMany(ExamQuestionItem::class, 'question_id');
    }

    public function attemptAnswers(): HasMany
    {
        return $this->hasMany(ExamAttemptAnswer::class, 'question_id');
    }
}
