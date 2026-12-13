<?php

namespace Modules\Auth\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Audit\Services\AuditService;
use Modules\Auth\Support\Rbac;
use Modules\Template\Models\Role;
use Modules\Template\Services\RbacSyncService;

class UserController extends Controller
{
    public function index(): JsonResponse
    {
        $users = User::with(['organization', 'roles:id,name,slug'])
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'users' => $users,
            'roles' => Rbac::roles(),
        ]);
    }

    public function store(Request $request, AuditService $audit, RbacSyncService $rbac): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'username' => ['nullable', 'string', 'max:64', 'unique:users,username'],
            'email' => ['required', 'email', 'max:160', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', Rule::in(Rbac::roleNames())],
            'organization_id' => ['nullable', 'exists:organizations,id'],
            'is_active' => ['boolean'],
        ]);

        if ($actor->role !== Rbac::ROLE_SUPERADMIN && in_array($data['role'], [Rbac::ROLE_SUPERADMIN, Rbac::ROLE_OWNER], true)) {
            throw ValidationException::withMessages([
                'role' => ['Hanya Superadmin yang dapat membuat akun Superadmin atau Owner.'],
            ]);
        }

        if ($data['role'] === Rbac::ROLE_CLIENT && empty($data['organization_id'])) {
            throw ValidationException::withMessages([
                'organization_id' => ['Akun role client wajib dikaitkan dengan sekolah/yayasan.'],
            ]);
        }

        $username = filled($data['username'] ?? null)
            ? Str::lower(trim((string) $data['username']))
            : Str::before(Str::lower($data['email']), '@');
        if (User::where('username', $username)->exists()) {
            $username .= '_' . Str::lower(Str::random(4));
        }

        $primaryRole = Role::where('slug', $data['role'])->first();

        $user = User::create([
            'name' => $data['name'],
            'username' => $username,
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'role' => $data['role'],
            'active_role_id' => $primaryRole?->id,
            'organization_id' => $data['role'] === Rbac::ROLE_CLIENT ? $data['organization_id'] : null,
            'is_active' => $data['is_active'] ?? true,
        ]);

        $rbac->syncUserDefaultRole($user);

        $audit->record($actor, 'user.created', 'User', $user->id, "Membuat akun {$user->email} ({$user->role})", null, $request);

        return response()->json(['user' => $user->load('organization')], 201);
    }

    public function update(Request $request, User $user, AuditService $audit, RbacSyncService $rbac): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'username' => ['sometimes', 'nullable', 'string', 'max:64', Rule::unique('users', 'username')->ignore($user->id)],
            'role' => ['sometimes', Rule::in(Rbac::roleNames())],
            'organization_id' => ['nullable', 'exists:organizations,id'],
            'is_active' => ['sometimes', 'boolean'],
            'password' => ['nullable', 'string', 'min:8'],
        ]);

        if (isset($data['role']) && $actor->role !== Rbac::ROLE_SUPERADMIN && in_array($data['role'], [Rbac::ROLE_SUPERADMIN, Rbac::ROLE_OWNER], true)) {
            throw ValidationException::withMessages([
                'role' => ['Hanya Superadmin yang dapat menetapkan role Superadmin atau Owner.'],
            ]);
        }

        $targetRole = $data['role'] ?? $user->role;
        $targetOrg = array_key_exists('organization_id', $data) ? $data['organization_id'] : $user->organization_id;

        if ($targetRole === Rbac::ROLE_CLIENT && empty($targetOrg)) {
            throw ValidationException::withMessages([
                'organization_id' => ['Akun role client wajib dikaitkan dengan sekolah/yayasan.'],
            ]);
        }

        $payload = [];
        foreach (['name', 'username', 'role', 'is_active'] as $field) {
            if (array_key_exists($field, $data)) {
                $payload[$field] = $data[$field];
            }
        }
        $payload['organization_id'] = $targetRole === Rbac::ROLE_CLIENT ? $targetOrg : null;

        if (! empty($data['password'])) {
            $payload['password'] = Hash::make($data['password']);
        }

        if (isset($payload['role'])) {
            $newRole = Role::where('slug', $payload['role'])->first();
            if ($newRole) {
                $payload['active_role_id'] = $newRole->id;
            }
        }

        $user->update($payload);
        $rbac->syncUserDefaultRole($user->fresh());

        $audit->record($actor, 'user.updated', 'User', $user->id, "Memperbarui akun {$user->email}", $payload, $request);

        return response()->json(['user' => $user->fresh()->load('organization')]);
    }
}
