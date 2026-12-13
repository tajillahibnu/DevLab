<?php

namespace Modules\Auth\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\Audit\Services\AuditService;
use Modules\Template\Models\Role;
use Modules\Template\Services\RbacSyncService;

class AuthController extends Controller
{
    public function csrfToken(): JsonResponse
    {
        return response()->json(['csrf_token' => csrf_token()]);
    }

    public function login(Request $request, AuditService $audit, RbacSyncService $rbac): JsonResponse
    {
        $credentials = $request->validate([
            'identity' => ['nullable', 'string'],
            'email' => ['nullable', 'string'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ]);

        $loginId = trim((string) ($credentials['identity'] ?? $credentials['email'] ?? ''));
        if ($loginId === '') {
            throw ValidationException::withMessages([
                'identity' => ['Email atau username wajib diisi.'],
            ]);
        }

        $user = User::query()
            ->where('email', $loginId)
            ->orWhere('username', $loginId)
            ->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'identity' => ['Email/username atau kata sandi tidak valid.'],
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'identity' => ['Akun ini sedang dinonaktifkan oleh administrator.'],
            ]);
        }

        Auth::login($user, (bool) ($credentials['remember'] ?? false));
        $request->session()->regenerate();
        $rbac->syncUserDefaultRole($user);

        $audit->record($user, 'auth.login', 'User', $user->id, 'Pengguna masuk ke portal Monitoring Sekolah', null, $request);

        return response()->json([
            'user' => $user->load('organization'),
            'menus' => $rbac->resolveMenuTree($user),
        ]);
    }

    public function switchRole(Request $request, AuditService $audit, RbacSyncService $rbac): JsonResponse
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

        if (! $role && $user->role === 'superadmin') {
            $role = Role::where('id', $data['role_id'])->where('is_active', true)->first();
        }

        if (! $role) {
            throw ValidationException::withMessages([
                'role_id' => ['Role tersebut tidak dimiliki oleh akun Anda atau sedang nonaktif.'],
            ]);
        }

        $user->forceFill([
            'active_role_id' => $role->id,
            'role' => $role->slug,
        ])->save();

        $audit->record($user, 'auth.switch_role', 'Role', $role->id, "Mengganti peran aktif ke {$role->name}", null, $request);

        return response()->json([
            'user' => $user->fresh()->load('organization'),
            'menus' => $rbac->resolveMenuTree($user->fresh()),
        ]);
    }

    public function me(Request $request, RbacSyncService $rbac): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'user' => $user->load('organization'),
            'menus' => $rbac->resolveMenuTree($user),
        ]);
    }

    public function logout(Request $request, AuditService $audit): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        if ($user) {
            $audit->record($user, 'auth.logout', 'User', $user->id, 'Pengguna keluar dari portal Monitoring Sekolah', null, $request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['ok' => true]);
    }
}
