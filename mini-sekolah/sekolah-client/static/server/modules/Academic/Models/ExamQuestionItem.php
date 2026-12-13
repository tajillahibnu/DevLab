<?php

namespace Modules\Academic\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamQuestionItem extends Model
{
    protected $fillable = [
        'online_exam_id',
        'question_id',
        'order_num',
        'points',
        'question_seconds_override',
    ];

    public function exam(): BelongsTo
    {
        return $this->belongsTo(OnlineExam::class, 'online_exam_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(QuestionBank::class, 'question_id');
    }

    public function effectiveSeconds(?int $examDefaultSeconds): ?int
    {
        return $this->question_seconds_override
            ?? $this->question?->default_seconds
            ?? $examDefaultSeconds;
    }
}
