<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Modules\Auth\Support\Rbac;
use Modules\Client\Models\Organization;
use Modules\Management\Models\Role;
use Modules\Management\Services\RbacSyncService;

#[Fillable(['name', 'username', 'email', 'password', 'role', 'active_role_id', 'organization_id', 'is_active'])]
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

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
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

        return Rbac::roles()[$this->role]['label'] ?? $this->role;
    }

    /**
     * @return list<array{id: int, name: string, slug: string, is_primary: bool}>
     */
    public function getAssignedRolesAttribute(): array
    {
        return app(RbacSyncService::class)->resolveUserRoles($this);
    }
}
