<?php

namespace App\Models;

use App\Support\HospitalRbac;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $appends = ['permissions', 'role_label'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function staffProfile(): HasOne
    {
        return $this->hasOne(StaffProfile::class);
    }

    public function hasPermission(string $permission): bool
    {
        return HospitalRbac::hasPermission($this, $permission);
    }

    /**
     * @return list<string>
     */
    public function getPermissionsAttribute(): array
    {
        return $this->is_active ? HospitalRbac::permissionsFor($this->role) : [];
    }

    public function getRoleLabelAttribute(): string
    {
        return HospitalRbac::roles()[$this->role]['label'] ?? $this->role;
    }
}
