<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditService;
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
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        $remember = (bool) ($credentials['remember'] ?? false);
        unset($credentials['remember']);

        if (! Auth::attempt($credentials, $remember)) {
            throw ValidationException::withMessages([
                'email' => ['Email atau kata sandi tidak valid.'],
            ]);
        }

        /** @var User $user */
        $user = $request->user();
        if (! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            throw ValidationException::withMessages([
                'email' => ['Akun Anda sedang dinonaktifkan. Hubungi administrator.'],
            ]);
        }

        $request->session()->regenerate();
        $user->load('organization');

        $audit->record($user, 'auth.login', 'User', $user->id, "Login ke Monitoring SIMRS ({$user->role})", null, $request);

        return response()->json(['user' => $user]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user()->load('organization');

        return response()->json(['user' => $user]);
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
