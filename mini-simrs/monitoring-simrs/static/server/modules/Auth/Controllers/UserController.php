<?php

namespace Modules\Auth\Controllers;

use App\Http\Controllers\Controller;

use App\Models\User;
use Modules\Audit\Services\AuditService;
use Modules\Auth\Support\Rbac;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'users' => User::with('organization')->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request, AuditService $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:160', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', 'string', Rule::in(Rbac::roleNames())],
            'organization_id' => ['nullable', 'exists:organizations,id'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $this->guardRoleHierarchy($actor, $data['role'], $data['organization_id'] ?? null);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => $data['role'],
            'organization_id' => $data['role'] === Rbac::ROLE_CLIENT ? $data['organization_id'] : null,
            'is_active' => $data['is_active'] ?? true,
        ])->load('organization');

        $audit->record($actor, 'user.created', 'User', $user->id, "Membuat pengguna {$user->email} ({$user->role})", null, $request);

        return response()->json(['user' => $user], 201);
    }

    public function update(Request $request, User $user, AuditService $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        if ($user->role === Rbac::ROLE_SUPERADMIN && $actor->role !== Rbac::ROLE_SUPERADMIN) {
            return response()->json(['message' => 'Hanya superadmin yang dapat mengubah akun superadmin.'], 403);
        }

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'role' => ['sometimes', 'string', Rule::in(Rbac::roleNames())],
            'organization_id' => ['nullable', 'exists:organizations,id'],
            'is_active' => ['sometimes', 'boolean'],
            'password' => ['nullable', 'string', 'min:8'],
        ]);

        $nextRole = $data['role'] ?? $user->role;
        $nextOrgId = array_key_exists('organization_id', $data) ? $data['organization_id'] : $user->organization_id;

        $this->guardRoleHierarchy($actor, $nextRole, $nextOrgId);

        if ($user->id === $actor->id && array_key_exists('is_active', $data) && ! $data['is_active']) {
            throw ValidationException::withMessages(['is_active' => ['Tidak dapat menonaktifkan akun sendiri.']]);
        }

        $payload = array_filter([
            'name' => $data['name'] ?? null,
            'role' => $nextRole,
            'organization_id' => $nextRole === Rbac::ROLE_CLIENT ? $nextOrgId : null,
        ], fn ($v) => $v !== null);

        if ($nextRole !== Rbac::ROLE_CLIENT) {
            $payload['organization_id'] = null;
        }
        if (array_key_exists('is_active', $data)) {
            $payload['is_active'] = $data['is_active'];
        }
        if (! empty($data['password'])) {
            $payload['password'] = $data['password'];
        }

        $user->update($payload);
        $user->load('organization');

        $audit->record($actor, 'user.updated', 'User', $user->id, "Memperbarui pengguna {$user->email}", ['role' => $user->role], $request);

        return response()->json(['user' => $user]);
    }

    private function guardRoleHierarchy(User $actor, string $targetRole, ?int $organizationId): void
    {
        if ($targetRole === Rbac::ROLE_SUPERADMIN && $actor->role !== Rbac::ROLE_SUPERADMIN) {
            throw ValidationException::withMessages([
                'role' => ['Hanya superadmin yang dapat menetapkan peran superadmin.'],
            ]);
        }

        if ($targetRole === Rbac::ROLE_CLIENT && ! $organizationId) {
            throw ValidationException::withMessages([
                'organization_id' => ['Pengguna dengan peran client wajib terikat pada klinik/rumah sakit.'],
            ]);
        }
    }
}
