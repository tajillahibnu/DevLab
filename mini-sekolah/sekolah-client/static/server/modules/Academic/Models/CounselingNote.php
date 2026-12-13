<?php

namespace Modules\Academic\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Hris\Models\StaffProfile;

class CounselingNote extends Model
{
    protected $fillable = [
        'student_id',
        'counselor_staff_id',
        'note_date',
        'category',
        'points',
        'summary',
        'follow_up',
        'parent_notified',
    ];

    protected function casts(): array
    {
        return [
            'note_date' => 'date',
            'parent_notified' => 'boolean',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function counselor(): BelongsTo
    {
        return $this->belongsTo(StaffProfile::class, 'counselor_staff_id');
    }
}
