<?php

namespace Modules\Auth\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\Auth\Support\SchoolRbac;
use Modules\License\Services\LicenseService;
use Modules\Template\Models\Role;
use Modules\Template\Services\RbacSyncService;

class AuthController extends Controller
{
    public function csrfToken(): JsonResponse
    {
        return response()->json(['csrf_token' => csrf_token()]);
    }

    public function login(Request $request, RbacSyncService $rbac, LicenseService $licenseService): JsonResponse
    {
        $credentials = $request->validate([
            'identity' => ['nullable', 'string'],
            'email' => ['nullable', 'string'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ]);

        $loginId = trim((string) ($credentials['identity'] ?? $credentials['email'] ?? ''));
        if ($loginId === '') {
            throw ValidationException::withMessages(['identity' => ['Email atau username wajib diisi.']]);
        }

        $user = User::query()
            ->where('email', $loginId)
            ->orWhere('username', $loginId)
            ->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages(['identity' => ['Email/username atau kata sandi tidak valid.']]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages(['identity' => ['Akun ini sedang dinonaktifkan.']]);
        }

        Auth::login($user, (bool) ($credentials['remember'] ?? false));
        $request->session()->regenerate();
        $rbac->syncUserDefaultRole($user);

        return response()->json([
            'user' => $user->fresh(),
            'menus' => $rbac->resolveMenuTree($user->fresh()),
            'print_eligibility' => $licenseService->evaluatePrintEligibility(),
        ]);
    }

    public function switchRole(Request $request, RbacSyncService $rbac): JsonResponse
    {
        $data = $request->validate([
            'role_id' => ['required', 'integer', 'exists:roles,id'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $role = $user->roles()
            ->where('roles.id', $data['role_id'])
            ->where('roles.is_active', true)
            ->first();

        $canSwitchAllRoles = $user->role === SchoolRbac::ROLE_SUPERADMIN
            || $user->roles()->where('roles.slug', SchoolRbac::ROLE_SUPERADMIN)->exists();

        if (! $role && $canSwitchAllRoles) {
            $role = Role::where('id', $data['role_id'])->where('is_active', true)->first();
        }

        if (! $role) {
            throw ValidationException::withMessages(['role_id' => ['Role tidak dimiliki akun ini atau nonaktif.']]);
        }

        $user->forceFill([
            'active_role_id' => $role->id,
            'role' => $role->slug,
        ])->save();

        return response()->json([
            'user' => $user->fresh(),
            'menus' => $rbac->resolveMenuTree($user->fresh()),
        ]);
    }

    public function me(Request $request, RbacSyncService $rbac, LicenseService $licenseService): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'user' => $user,
            'menus' => $rbac->resolveMenuTree($user),
            'print_eligibility' => $licenseService->evaluatePrintEligibility(),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['ok' => true]);
    }

    public function roles(): JsonResponse
    {
        return response()->json([
            'roles' => SchoolRbac::roles(),
            'permissions' => SchoolRbac::PERMISSIONS,
        ]);
    }
}
