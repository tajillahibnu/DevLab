<?php

namespace Modules\Hris\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StaffProfile extends Model
{
    protected $fillable = [
        'user_id',
        'unit_id',
        'employee_code',
        'nik',
        'nuptk',
        'name',
        'profession',
        'specialization',
        'employment_type',
        'sertifikasi_number',
        'sertifikasi_status',
        'sertifikasi_expires_at',
        'phone',
        'email',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'sertifikasi_expires_at' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(TeachingSchedule::class);
    }
}
