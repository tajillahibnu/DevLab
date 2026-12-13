<?php

namespace Modules\Queue\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Academic\Models\Student;
use Modules\Hris\Models\Unit;

class Queue extends Model
{
    protected $fillable = [
        'queue_date',
        'queue_channel_id',
        'unit_id',
        'student_id',
        'teaching_schedule_id',
        'queue_number',
        'visitor_name',
        'visitor_phone',
        'service_purpose',
        'source',
        'status',
        'called_at',
        'completed_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'queue_date' => 'date',
            'called_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(QueueChannel::class, 'queue_channel_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
