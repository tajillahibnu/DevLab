<?php

namespace Modules\License\Controllers;

use App\Http\Controllers\Controller;

use Modules\License\Models\Activation;
use Modules\Audit\Models\AuditLog;
use Modules\Billing\Models\BalanceLedger;
use Modules\License\Models\SigningKey;
use App\Models\User;
use Modules\License\Services\ActivationService;
use Modules\Audit\Services\AuditService;
use Modules\License\Services\CryptoSigningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;

class ActivationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = Activation::with(['order', 'installation.organization', 'package', 'signingKey', 'issuer'])
            ->orderByDesc('id');

        if ($user->isClientScoped()) {
            $query->whereHas('installation', fn ($q) => $q->where('organization_id', $user->organization_id));
        }

        $activations = $query->get()->map(function (Activation $act) {
            $item = $act->toArray();
            if ($act->claim_token_encrypted) {
                $item['claim_token'] = Crypt::decryptString($act->claim_token_encrypted);
            }

            return $item;
        });

        return response()->json(['activations' => $activations]);
    }

    public function issue(Request $request, ActivationService $service): JsonResponse
    {
        $data = $request->validate([
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'channel' => ['required', Rule::in(['offline_secret', 'online_link'])],
            'request_code_raw' => ['nullable', 'string', 'max:4000'],
            'remaining_balance_handling_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $result = $service->issue($data, $request->user(), $request);

        return response()->json([
            'activation' => $result['activation'],
            'claim_token' => $result['claim_token'],
        ], 201);
    }

    public function revoke(Request $request, Activation $activation, ActivationService $service): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $revoked = $service->revoke($activation, $data['reason'], $request->user(), $request);

        return response()->json(['activation' => $revoked]);
    }

    public function ledgers(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $query = BalanceLedger::with(['installation.organization', 'activation', 'actor'])
            ->orderByDesc('id')
            ->limit(100);

        if ($user->isClientScoped()) {
            $query->whereHas('installation', fn ($q) => $q->where('organization_id', $user->organization_id));
        }

        return response()->json(['ledgers' => $query->get()]);
    }

    public function auditLogs(): JsonResponse
    {
        return response()->json([
            'audit_logs' => AuditLog::with('user')->orderByDesc('id')->limit(150)->get(),
        ]);
    }

    public function signingKeys(CryptoSigningService $crypto, Request $request): JsonResponse
    {
        $crypto->ensureActiveKey($request->user());

        return response()->json([
            'signing_keys' => SigningKey::orderByDesc('id')->get(['id', 'kid', 'algorithm', 'public_key_pem', 'is_active', 'created_at']),
        ]);
    }

    public function rotateSigningKey(Request $request, CryptoSigningService $crypto, AuditService $audit): JsonResponse
    {
        $newKey = $crypto->rotateKey($request->user());

        $audit->record(
            $request->user(),
            'signing_key.rotated',
            'SigningKey',
            $newKey->id,
            "Merotasi kunci tanda tangan aktif ke {$newKey->kid}",
            null,
            $request,
        );

        return response()->json([
            'signing_key' => $newKey->only(['id', 'kid', 'algorithm', 'public_key_pem', 'is_active', 'created_at']),
        ], 201);
    }
}
