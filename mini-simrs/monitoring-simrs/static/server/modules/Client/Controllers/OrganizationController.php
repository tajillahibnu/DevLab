<?php

namespace Modules\Client\Controllers;

use App\Http\Controllers\Controller;

use Modules\Client\Models\Organization;
use App\Models\User;
use Modules\Audit\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class OrganizationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = Organization::withCount('installations')->orderByDesc('id');
        if ($user->isClientScoped()) {
            $query->where('id', $user->organization_id);
        }

        return response()->json(['organizations' => $query->get()]);
    }

    public function store(Request $request, AuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:32', 'unique:organizations,code'],
            'name' => ['required', 'string', 'max:160'],
            'facility_type' => ['required', Rule::in(['klinik', 'rs'])],
            'email' => ['nullable', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $data['code'] = $data['code'] ?? ('FASKES-' . Str::upper(Str::random(6)));

        $org = Organization::create($data);

        $audit->record($request->user(), 'organization.created', 'Organization', $org->id, "Menambahkan faskes {$org->name} ({$org->code})", null, $request);

        return response()->json(['organization' => $org->loadCount('installations')], 201);
    }

    public function update(Request $request, Organization $organization, AuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'facility_type' => ['sometimes', Rule::in(['klinik', 'rs'])],
            'email' => ['nullable', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $organization->update($data);

        $audit->record($request->user(), 'organization.updated', 'Organization', $organization->id, "Memperbarui faskes {$organization->name}", null, $request);

        return response()->json(['organization' => $organization->loadCount('installations')]);
    }
}
