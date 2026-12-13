<?php

namespace Modules\Billing\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Audit\Services\AuditService;
use Modules\Billing\Models\Package;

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
            'quota_amount' => ['nullable', 'integer', 'min:1'],
            'duration_days' => ['nullable', 'integer', 'min:1'],
            'price_idr' => ['required', 'integer', 'min:0'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->validateModeFields($data);

        $package = Package::create($data);
        $audit->record($request->user(), 'package.created', 'Package', $package->id, "Menambahkan paket {$package->name}", null, $request);

        return response()->json(['package' => $package], 201);
    }

    public function update(Request $request, Package $package, AuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:160'],
            'quota_amount' => ['nullable', 'integer', 'min:1'],
            'duration_days' => ['nullable', 'integer', 'min:1'],
            'price_idr' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $merged = array_merge($package->only(['billing_mode', 'quota_amount', 'duration_days']), $data);
        $this->validateModeFields($merged);

        $package->update($data);
        $audit->record($request->user(), 'package.updated', 'Package', $package->id, "Memperbarui paket {$package->name}", $data, $request);

        return response()->json(['package' => $package->fresh()]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function validateModeFields(array $data): void
    {
        if (($data['billing_mode'] ?? null) === 'balance' && empty($data['quota_amount'])) {
            throw ValidationException::withMessages(['quota_amount' => ['Paket saldo wajib memiliki quota_amount.']]);
        }
        if (($data['billing_mode'] ?? null) === 'monthly' && empty($data['duration_days'])) {
            throw ValidationException::withMessages(['duration_days' => ['Paket kontrak bulanan/tahunan wajib memiliki duration_days.']]);
        }
    }
}
