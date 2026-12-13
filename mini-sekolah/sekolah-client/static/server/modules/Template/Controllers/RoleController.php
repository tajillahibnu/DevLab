<?php

namespace Modules\Template\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Auth\Support\SchoolRbac;
use Modules\Template\Models\Permission;
use Modules\Template\Models\Role;

class RoleController extends Controller
{
    public function index(): JsonResponse
    {
        $roles = Role::query()
            ->with(['menus:id,label,to', 'permissions:id,slug,name'])
            ->orderBy('id')
            ->get()
            ->map(fn (Role $r) => [
                'id' => $r->id,
                'name' => $r->name,
                'slug' => $r->slug,
                'scope' => $r->scope,
                'description' => $r->description,
                'is_active' => $r->is_active,
                'is_system' => $r->is_system,
                'menu_ids' => $r->menus->pluck('id')->values()->all(),
                'permission_ids' => $r->permissions->pluck('id')->values()->all(),
            ]);

        $permissions = Permission::query()
            ->orderBy('id')
            ->get(['id', 'menu_id', 'name', 'slug', 'description']);

        $users = User::query()
            ->with('roles:id,name,slug')
            ->orderBy('id')
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'username' => $u->username,
                'email' => $u->email,
                'role' => $u->role,
                'active_role_id' => $u->active_role_id,
                'is_active' => $u->is_active,
                'role_ids' => $u->roles->pluck('id')->values()->all(),
                'primary_role_id' => $u->roles->firstWhere('pivot.is_primary', true)?->id ?? $u->active_role_id,
            ]);

        return response()->json([
            'roles' => $roles,
            'permissions' => $permissions,
            'users' => $users,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'slug' => ['nullable', 'string', 'max:64', 'unique:roles,slug'],
            'scope' => ['sometimes', Rule::in(['internal', 'client'])],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'menu_ids' => ['sometimes', 'array'],
            'menu_ids.*' => ['integer', 'exists:menus,id'],
            'permission_ids' => ['sometimes', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);

        $slug = Str::slug($data['slug'] ?? $data['name'], '_');
        if (Role::where('slug', $slug)->exists()) {
            throw ValidationException::withMessages(['slug' => ['Slug role sudah digunakan.']]);
        }

        $role = Role::create([
            'name' => $data['name'],
            'slug' => $slug,
            'scope' => $data['scope'] ?? 'internal',
            'description' => $data['description'] ?? null,
            'is_active' => $data['is_active'] ?? true,
            'is_system' => false,
        ]);

        $role->menus()->sync($data['menu_ids'] ?? []);
        $role->permissions()->sync($data['permission_ids'] ?? []);

        $this->recordAudit($request, 'rbac.role_created', 'Role', $role->id, "Menambahkan role {$role->name}");

        return response()->json(['role' => $role], 201);
    }

    public function update(Request $request, Role $role): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'menu_ids' => ['sometimes', 'array'],
            'menu_ids.*' => ['integer', 'exists:menus,id'],
            'permission_ids' => ['sometimes', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);

        if ($role->slug === SchoolRbac::ROLE_SUPERADMIN && array_key_exists('is_active', $data) && ! $data['is_active']) {
            throw ValidationException::withMessages([
                'is_active' => ['Role Superadmin tidak boleh dinonaktifkan.'],
            ]);
        }

        $menuIds = $data['menu_ids'] ?? null;
        $permIds = $data['permission_ids'] ?? null;
        unset($data['menu_ids'], $data['permission_ids']);

        $role->update($data);

        if ($menuIds !== null) {
            $role->menus()->sync($menuIds);
        }
        if ($permIds !== null) {
            $role->permissions()->sync($permIds);
        }

        $this->recordAudit($request, 'rbac.role_updated', 'Role', $role->id, "Memperbarui role {$role->name}");

        return response()->json(['role' => $role]);
    }

    public function syncUserRoles(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['integer', 'exists:roles,id'],
            'primary_role_id' => ['nullable', 'integer', 'exists:roles,id'],
        ]);

        $primaryId = $data['primary_role_id'] ?? $data['role_ids'][0];
        if (! in_array($primaryId, $data['role_ids'], true)) {
            $primaryId = $data['role_ids'][0];
        }

        $syncPayload = [];
        foreach ($data['role_ids'] as $rid) {
            $syncPayload[$rid] = ['is_primary' => ((int) $rid === (int) $primaryId)];
        }
        $user->roles()->sync($syncPayload);

        $primaryRole = Role::find($primaryId);
        if ($primaryRole) {
            $user->forceFill([
                'role' => $primaryRole->slug,
                'active_role_id' => $primaryRole->id,
            ])->save();
        }

        $this->recordAudit($request, 'rbac.user_roles_synced', 'User', $user->id, "Memperbarui multi-role untuk {$user->name}");

        return response()->json(['user' => $user->fresh()]);
    }

    private function recordAudit(Request $request, string $action, string $type, int $id, string $summary): void
    {
        $auditClass = 'Modules\\Academic\\Services\\AcademicAuditService';
        if (class_exists($auditClass)) {
            app($auditClass)->record($request->user(), $action, $type, $id, $summary);
        }
    }
}
