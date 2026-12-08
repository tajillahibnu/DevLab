<?php

namespace Modules\Billing\Controllers;

use App\Http\Controllers\Controller;

use Modules\Client\Models\Installation;
use Modules\Billing\Models\Order;
use Modules\Billing\Models\Package;
use App\Models\User;
use Modules\Audit\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = Order::with(['organization', 'installation', 'package', 'verifier', 'creator'])
            ->orderByDesc('id');

        if ($user->isClientScoped()) {
            $query->where('organization_id', $user->organization_id);
        }

        return response()->json(['orders' => $query->get()]);
    }

    public function store(Request $request, AuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'installation_id' => ['required', 'exists:installations,id'],
            'package_id' => ['required', 'exists:packages,id'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'payment_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $installation = Installation::findOrFail($data['installation_id']);
        $package = Package::findOrFail($data['package_id']);

        if (! $package->is_active) {
            throw ValidationException::withMessages(['package_id' => ['Paket ini sedang tidak aktif.']]);
        }

        if ($installation->connectivity_mode === 'offline' && $package->billing_mode === 'balance') {
            throw ValidationException::withMessages([
                'package_id' => ['Instalasi mode offline hanya diperbolehkan membeli paket kontrak masa berlaku (monthly).'],
            ]);
        }

        $order = Order::create([
            'order_number' => 'ORD-' . now()->format('Ymd') . '-' . Str::upper(Str::random(5)),
            'organization_id' => $installation->organization_id,
            'installation_id' => $installation->id,
            'package_id' => $package->id,
            'amount_idr' => $package->price_idr,
            'payment_status' => 'pending',
            'payment_reference' => $data['payment_reference'] ?? null,
            'payment_notes' => $data['payment_notes'] ?? null,
            'created_by' => $request->user()->id,
        ])->load(['organization', 'installation', 'package', 'creator']);

        $audit->record(
            $request->user(),
            'order.created',
            'Order',
            $order->id,
            "Membuat order {$order->order_number} untuk {$installation->name}",
            ['package_code' => $package->code, 'amount_idr' => $order->amount_idr],
            $request,
        );

        return response()->json(['order' => $order], 201);
    }

    public function verify(Request $request, Order $order, AuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'payment_status' => ['required', Rule::in(['verified', 'rejected'])],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'payment_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($order->payment_status === 'verified' && $data['payment_status'] === 'verified') {
            throw ValidationException::withMessages(['payment_status' => ['Order sudah terverifikasi sebelumnya.']]);
        }

        $order->update([
            'payment_status' => $data['payment_status'],
            'payment_reference' => $data['payment_reference'] ?? $order->payment_reference,
            'payment_notes' => $data['payment_notes'] ?? $order->payment_notes,
            'verified_by' => $request->user()->id,
            'verified_at' => now(),
        ]);

        $audit->record(
            $request->user(),
            "order.{$data['payment_status']}",
            'Order',
            $order->id,
            "Status pembayaran order {$order->order_number} diubah menjadi {$data['payment_status']}",
            ['payment_reference' => $order->payment_reference],
            $request,
        );

        return response()->json(['order' => $order->load(['organization', 'installation', 'package', 'verifier', 'creator'])]);
    }
}
