<?php

namespace App\Http\Controllers;

use App\Models\Installation;
use App\Models\SigningKey;
use App\Services\ActivationService;
use App\Services\CryptoSigningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientGatewayController extends Controller
{
    public function publicKeys(CryptoSigningService $crypto): JsonResponse
    {
        $crypto->ensureActiveKey();

        return response()->json([
            'public_keys' => SigningKey::orderByDesc('id')
                ->get(['kid', 'algorithm', 'public_key_pem', 'is_active']),
        ]);
    }

    public function claim(Request $request, ActivationService $service): JsonResponse
    {
        $data = $request->validate([
            'claim_token' => ['required', 'string'],
            'installation_uid' => ['required', 'string'],
        ]);

        if ($request->user()?->isClientScoped()) {
            $belongs = Installation::where('installation_uid', $data['installation_uid'])
                ->where('organization_id', $request->user()->organization_id)
                ->exists();

            if (! $belongs) {
                return response()->json(['message' => 'Instalasi bukan milik organisasi Anda.'], 403);
            }
        }

        $activation = $service->claimOnline($data['claim_token'], $data['installation_uid'], $request);

        return response()->json([
            'activation_code' => $activation->activation_code,
            'status' => $activation->status,
            'signed_payload' => $activation->signed_payload,
            'public_key_pem' => $activation->signingKey->public_key_pem,
            'kid' => $activation->signingKey->kid,
        ]);
    }

    public function deductEncounter(Request $request, ActivationService $service): JsonResponse
    {
        $data = $request->validate([
            'installation_uid' => ['required', 'string'],
            'encounter_ref' => ['required', 'string', 'max:96'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $bearerToken = $request->bearerToken();
        if (! $bearerToken) {
            return response()->json(['message' => 'API token instalasi wajib disertakan.'], 401);
        }

        $installation = Installation::where('installation_uid', $data['installation_uid'])->first();
        if (! $installation || ! $installation->api_token_hash || ! hash_equals($installation->api_token_hash, hash('sha256', $bearerToken))) {
            return response()->json(['message' => 'Kredensial instalasi tidak valid.'], 401);
        }

        $result = $service->deductOnlineEncounter(
            $installation,
            $data['encounter_ref'],
            $data['note'] ?? null,
            $request,
        );

        return response()->json($result);
    }
}
