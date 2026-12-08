<?php

namespace Modules\Auth\Controllers;

use App\Http\Controllers\Controller;

use App\Models\User;
use Modules\His\Services\ClinicalAuditService;
use Modules\Auth\Support\HospitalRbac;
use Modules\Management\Models\Role;
use Modules\Management\Services\RbacSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function csrfToken(): JsonResponse
    {
        return response()->json(['csrf_token' => csrf_token()]);
    }

    public function login(Request $request, ClinicalAuditService $audit): JsonResponse
    {
        $validated = $request->validate([
            'identity' => ['required_without:email', 'nullable', 'string', 'max:160'],
            'email' => ['required_without:identity', 'nullable', 'string', 'max:160'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        $identity = trim((string) ($validated['identity'] ?? $validated['email'] ?? ''));
        if ($identity === '') {
            throw ValidationException::withMessages([
                'identity' => ['Email atau username wajib diisi.'],
            ]);
        }

        $fieldType = filter_var($identity, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $remember = (bool) ($validated['remember'] ?? false);

        if (! Auth::attempt([$fieldType => $identity, 'password' => $validated['password']], $remember)) {
            throw ValidationException::withMessages([
                'identity' => ['Email/username atau kata sandi tidak valid.'],
            ]);
        }

        /** @var User $user */
        $user = $request->user();
        if (! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            throw ValidationException::withMessages([
                'identity' => ['Akun Anda sedang dinonaktifkan.'],
            ]);
        }

        $request->session()->regenerate();
        $rbac = app(RbacSyncService::class);
        $rbac->syncUserDefaultRole($user);
        $audit->record($user, 'auth.login', 'User', $user->id, "Login ke SIMRS Client ({$user->role})", null, $request);

        return response()->json([
            'user' => $user->fresh(),
            'menus' => $rbac->resolveMenuTree($user),
        ]);
    }

    public function me(Request $request, RbacSyncService $rbac): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user' => $user,
            'menus' => $user ? $rbac->resolveMenuTree($user) : [],
        ]);
    }

    public function switchRole(Request $request, RbacSyncService $rbac, ClinicalAuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'role_id' => ['required', 'integer', 'exists:roles,id'],
        ]);

        /** @var User $user */
        $user = $request->user();

        /** @var Role|null $targetRole */
        $targetRole = $user->roles()
            ->where('roles.id', $data['role_id'])
            ->where('roles.is_active', true)
            ->first();

        if (! $targetRole) {
            throw ValidationException::withMessages([
                'role_id' => ['Anda tidak memiliki hak akses untuk beralih ke role tersebut.'],
            ]);
        }

        $user->forceFill([
            'active_role_id' => $targetRole->id,
            'role' => $targetRole->slug,
        ])->save();

        $audit->record($user, 'auth.switch_role', 'Role', $targetRole->id, "Beralih peran aktif ke {$targetRole->name} ({$targetRole->slug})", null, $request);

        return response()->json([
            'user' => $user->fresh(),
            'menus' => $rbac->resolveMenuTree($user->fresh()),
        ]);
    }

    public function logout(Request $request, ClinicalAuditService $audit): JsonResponse
    {
        $user = $request->user();
        if ($user) {
            $audit->record($user, 'auth.logout', 'User', $user->id, 'Logout dari SIMRS Client', null, $request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Logout berhasil.']);
    }

    public function roles(): JsonResponse
    {
        return response()->json([
            'roles' => HospitalRbac::roles(),
            'permissions' => HospitalRbac::PERMISSIONS,
        ]);
    }
}
