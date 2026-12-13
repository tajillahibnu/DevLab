<?php

namespace Modules\Queue\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Academic\Models\Student;
use Modules\Hris\Models\Unit;

class Reservation extends Model
{
    protected $fillable = [
        'reservation_code',
        'queue_channel_id',
        'unit_id',
        'student_id',
        'visitor_name',
        'visitor_phone',
        'nisn',
        'birth_date',
        'reserved_date',
        'slot_time',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'reserved_date' => 'date',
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
