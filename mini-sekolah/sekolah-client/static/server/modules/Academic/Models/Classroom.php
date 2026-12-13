<?php

namespace Modules\Academic\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Hris\Models\Room;
use Modules\Hris\Models\StaffProfile;
use Modules\Hris\Models\Unit;

class Classroom extends Model
{
    protected $fillable = [
        'code',
        'name',
        'grade_level',
        'unit_id',
        'room_id',
        'homeroom_staff_id',
        'academic_year_id',
        'capacity',
        'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function homeroomStaff(): BelongsTo
    {
        return $this->belongsTo(StaffProfile::class, 'homeroom_staff_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class);
    }
}
