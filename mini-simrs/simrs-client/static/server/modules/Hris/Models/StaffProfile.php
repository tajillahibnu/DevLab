<?php

namespace Modules\Hris\Models;

use App\Models\User;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'unit_id',
    'employee_code',
    'nik',
    'name',
    'profession',
    'specialization',
    'str_number',
    'str_expires_at',
    'sip_number',
    'sip_expires_at',
    'phone',
    'email',
    'employment_type',
    'joined_at',
    'is_active',
])]
class StaffProfile extends Model
{
    protected $appends = ['str_status', 'sip_status'];

    protected function casts(): array
    {
        return [
            'str_expires_at' => 'date',
            'sip_expires_at' => 'date',
            'joined_at' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(DoctorSchedule::class, 'staff_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(StaffAttendance::class, 'staff_id');
    }

    public function getStrStatusAttribute(): string
    {
        return $this->evaluateCredentialStatus($this->str_number, $this->str_expires_at);
    }

    public function getSipStatusAttribute(): string
    {
        return $this->evaluateCredentialStatus($this->sip_number, $this->sip_expires_at);
    }

    private function evaluateCredentialStatus(?string $number, ?CarbonInterface $expiresAt): string
    {
        if (blank($number)) {
            return 'none';
        }
        if (! $expiresAt) {
            return 'valid';
        }
        if ($expiresAt->isPast()) {
            return 'expired';
        }
        if ($expiresAt->lte(now()->addDays(60))) {
            return 'expiring_soon';
        }

        return 'valid';
    }
}
