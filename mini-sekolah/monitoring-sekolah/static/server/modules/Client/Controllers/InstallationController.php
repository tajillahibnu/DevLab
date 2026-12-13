<?php

namespace Modules\Client\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Audit\Services\AuditService;
use Modules\Auth\Support\Rbac;
use Modules\Client\Models\Installation;

class InstallationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = Installation::with('organization')->orderByDesc('id');
        if ($user->isClientScoped()) {
            $query->where('organization_id', $user->organization_id);
        }

        return response()->json(['installations' => $query->get()]);
    }

    public function store(Request $request, AuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'organization_id' => ['required', 'exists:organizations,id'],
            'name' => ['required', 'string', 'max:160'],
            'installation_uid' => ['nullable', 'string', 'max:80', 'unique:installations,installation_uid'],
            'connectivity_mode' => ['required', Rule::in(['offline', 'online'])],
            'hardware_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $plainToken = 'inst_' . Str::random(40);
        $uid = $data['installation_uid'] ?? 'SCH-' . Str::upper(Str::random(10));

        $installation = Installation::create([
            'organization_id' => $data['organization_id'],
            'name' => $data['name'],
            'installation_uid' => $uid,
            'connectivity_mode' => $data['connectivity_mode'],
            'license_status' => 'pending',
            'api_token_hash' => hash('sha256', $plainToken),
            'hardware_notes' => $data['hardware_notes'] ?? null,
        ])->load('organization');

        $audit->record(
            $request->user(),
            'installation.created',
            'Installation',
            $installation->id,
            "Mendaftarkan instalasi {$installation->name} ({$installation->connectivity_mode})",
            ['installation_uid' => $installation->installation_uid],
            $request,
        );

        return response()->json([
            'installation' => $installation,
            'plain_api_token' => $plainToken,
        ], 201);
    }

    public function update(Request $request, Installation $installation, AuditService $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $rules = ['hardware_notes' => ['nullable', 'string', 'max:2000']];
        if ($actor->hasPermission('installations.manage')) {
            $rules['name'] = ['sometimes', 'string', 'max:160'];
            $rules['connectivity_mode'] = ['sometimes', Rule::in(['offline', 'online'])];
        }

        $data = $request->validate($rules);
        $installation->update($data);

        $audit->record(
            $actor,
            'installation.updated',
            'Installation',
            $installation->id,
            "Memperbarui instalasi {$installation->name}",
            $data,
            $request,
        );

        return response()->json(['installation' => $installation->fresh()->load('organization')]);
    }

    public function rotateApiToken(Request $request, Installation $installation, AuditService $audit): JsonResponse
    {
        if (! $request->user()->hasPermission('installations.manage') && $request->user()->role !== Rbac::ROLE_SUPERADMIN) {
            return response()->json(['message' => 'Tidak diizinkan merotasi API token.'], 403);
        }

        $plainToken = 'inst_' . Str::random(40);
        $installation->update(['api_token_hash' => hash('sha256', $plainToken)]);

        $audit->record(
            $request->user(),
            'installation.token_rotated',
            'Installation',
            $installation->id,
            "Merotasi API token instalasi {$installation->name}",
            null,
            $request,
        );

        return response()->json(['plain_api_token' => $plainToken]);
    }
}
