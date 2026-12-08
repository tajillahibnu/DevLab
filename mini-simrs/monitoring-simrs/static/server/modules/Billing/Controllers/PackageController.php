<?php

namespace Modules\Billing\Controllers;

use App\Http\Controllers\Controller;

use Modules\Billing\Models\Package;
use Modules\Audit\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PackageController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'packages' => Package::orderBy('billing_mode')->orderBy('price_idr')->get(),
        ]);
    }

    public function store(Request $request, AuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32', 'unique:packages,code'],
            'name' => ['required', 'string', 'max:160'],
            'billing_mode' => ['required', Rule::in(['balance', 'monthly'])],
            'quota_amount' => ['required_if:billing_mode,balance', 'nullable', 'integer', 'min:1'],
            'duration_days' => ['required_if:billing_mode,monthly', 'nullable', 'integer', 'min:1'],
            'price_idr' => ['required', 'integer', 'min:0'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $package = Package::create([
            'code' => strtoupper($data['code']),
            'name' => $data['name'],
            'billing_mode' => $data['billing_mode'],
            'quota_amount' => $data['billing_mode'] === 'balance' ? $data['quota_amount'] : null,
            'duration_days' => $data['billing_mode'] === 'monthly' ? $data['duration_days'] : null,
            'price_idr' => $data['price_idr'],
            'description' => $data['description'] ?? null,
        ]);

        $audit->record($request->user(), 'package.created', 'Package', $package->id, "Menambahkan paket {$package->code} ({$package->billing_mode})", null, $request);

        return response()->json(['package' => $package], 201);
    }

    public function update(Request $request, Package $package, AuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'price_idr' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $package->update($data);

        $audit->record($request->user(), 'package.updated', 'Package', $package->id, "Memperbarui paket {$package->code}", null, $request);

        return response()->json(['package' => $package]);
    }
}
