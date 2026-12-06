<?php

namespace App\Models;

use App\Support\Rbac;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'organization_id', 'is_active'])]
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

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function hasPermission(string $permission): bool
    {
        return Rbac::hasPermission($this, $permission);
    }

    public function isClientScoped(): bool
    {
        return $this->role === Rbac::ROLE_CLIENT;
    }

    /**
     * @return list<string>
     */
    public function getPermissionsAttribute(): array
    {
        return $this->is_active ? Rbac::permissionsFor($this->role) : [];
    }

    public function getRoleLabelAttribute(): string
    {
        return Rbac::roles()[$this->role]['label'] ?? $this->role;
    }
}
