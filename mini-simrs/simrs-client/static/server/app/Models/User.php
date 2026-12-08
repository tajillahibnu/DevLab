<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Modules\Auth\Support\HospitalRbac;
use Modules\Hris\Models\StaffProfile;
use Modules\Management\Models\Role;
use Modules\Management\Services\RbacSyncService;

#[Fillable(['name', 'username', 'email', 'password', 'role', 'active_role_id', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $appends = ['permissions', 'role_label', 'assigned_roles'];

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

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user')->withPivot('is_primary');
    }

    public function activeRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'active_role_id');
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
        if (! $this->is_active) {
            return [];
        }

        return app(RbacSyncService::class)->resolvePermissions($this);
    }

    public function getRoleLabelAttribute(): string
    {
        $active = app(RbacSyncService::class)->resolveActiveRole($this);
        if ($active) {
            return $active->name;
        }

        return HospitalRbac::roles()[$this->role]['label'] ?? $this->role;
    }

    /**
     * @return list<array{id: int, name: string, slug: string, is_primary: bool}>
     */
    public function getAssignedRolesAttribute(): array
    {
        return app(RbacSyncService::class)->resolveUserRoles($this);
    }
}
