<?php

namespace Modules\Auth\Controllers;

use App\Http\Controllers\Controller;

use App\Models\User;
use Modules\Audit\Services\AuditService;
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

    public function login(Request $request, AuditService $audit): JsonResponse
    {
        $validated = $request->validate([
            'identity' => ['required_without:email', 'nullable', 'string', 'max:160'],
            'email' => ['required_without:identity', 'nullable', 'string', 'max:160'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        $errorKey = $request->has('identity') ? 'identity' : 'email';
        $identity = trim((string) ($validated['identity'] ?? $validated['email'] ?? ''));
        if ($identity === '') {
            throw ValidationException::withMessages([
                $errorKey => ['Email atau username wajib diisi.'],
            ]);
        }

        $fieldType = filter_var($identity, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $remember = (bool) ($validated['remember'] ?? false);

        if (! Auth::attempt([$fieldType => $identity, 'password' => $validated['password']], $remember)) {
            throw ValidationException::withMessages([
                $errorKey => ['Email/username atau kata sandi tidak valid.'],
            ]);
        }

        /** @var User $user */
        $user = $request->user();
        if (! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            throw ValidationException::withMessages([
                $errorKey => ['Akun Anda sedang dinonaktifkan. Hubungi administrator.'],
            ]);
        }

        $request->session()->regenerate();
        $rbac = app(RbacSyncService::class);
        $rbac->syncUserDefaultRole($user);
        $user = $user->fresh('organization');

        $audit->record($user, 'auth.login', 'User', $user->id, "Login ke Monitoring SIMRS ({$user->role})", null, $request);

        return response()->json([
            'user' => $user,
            'menus' => $rbac->resolveMenuTree($user),
        ]);
    }

    public function me(Request $request, RbacSyncService $rbac): JsonResponse
    {
        /** @var User $user */
        $user = $request->user()->load('organization');

        return response()->json([
            'user' => $user,
            'menus' => $rbac->resolveMenuTree($user),
        ]);
    }

    public function switchRole(Request $request, RbacSyncService $rbac, AuditService $audit): JsonResponse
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

        $freshUser = $user->fresh('organization');
        $audit->record($freshUser, 'auth.switch_role', 'Role', $targetRole->id, "Beralih peran aktif ke {$targetRole->name} ({$targetRole->slug})", null, $request);

        return response()->json([
            'user' => $freshUser,
            'menus' => $rbac->resolveMenuTree($freshUser),
        ]);
    }

    public function logout(Request $request, AuditService $audit): JsonResponse
    {
        /** @var User|null $user */
        $user = $request->user();
        if ($user) {
            $audit->record($user, 'auth.logout', 'User', $user->id, 'Logout dari Monitoring SIMRS', null, $request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Logout berhasil.']);
    }
}
