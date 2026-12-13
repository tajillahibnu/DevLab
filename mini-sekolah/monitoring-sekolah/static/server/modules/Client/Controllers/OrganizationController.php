<?php

namespace Modules\Client\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Audit\Services\AuditService;
use Modules\Client\Models\Organization;

class OrganizationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = Organization::withCount('installations')->orderByDesc('id');
        if ($user->isClientScoped()) {
            $query->whereKey($user->organization_id);
        }

        return response()->json(['organizations' => $query->get()]);
    }

    public function store(Request $request, AuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'unique:organizations,code'],
            'npsn' => ['nullable', 'string', 'max:20', 'unique:organizations,npsn'],
            'name' => ['required', 'string', 'max:160'],
            'school_level' => ['required', Rule::in(['sd', 'smp', 'sma', 'smk', 'yayasan'])],
            'email' => ['nullable', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $org = Organization::create($data);
        $audit->record($request->user(), 'organization.created', 'Organization', $org->id, "Menambahkan sekolah/yayasan {$org->name}", null, $request);

        return response()->json(['organization' => $org->loadCount('installations')], 201);
    }

    public function update(Request $request, Organization $organization, AuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'npsn' => ['nullable', 'string', 'max:20', Rule::unique('organizations', 'npsn')->ignore($organization->id)],
            'name' => ['sometimes', 'string', 'max:160'],
            'school_level' => ['sometimes', Rule::in(['sd', 'smp', 'sma', 'smk', 'yayasan'])],
            'email' => ['nullable', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $organization->update($data);
        $audit->record($request->user(), 'organization.updated', 'Organization', $organization->id, "Memperbarui sekolah/yayasan {$organization->name}", $data, $request);

        return response()->json(['organization' => $organization->loadCount('installations')]);
    }
}
