<?php

namespace Modules\License\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Modules\License\Models\LocalUsageLedger;
use Modules\License\Models\SyncOutbox;
use Modules\License\Services\LicenseService;

class LicenseController extends Controller
{
    public function status(LicenseService $service): JsonResponse
    {
        $setting = $service->currentSetting();

        return response()->json([
            'setting' => [
                'id' => $setting->id,
                'school_name' => $setting->school_name,
                'npsn' => $setting->npsn,
                'installation_uid' => $setting->installation_uid,
                'connectivity_mode' => $setting->connectivity_mode,
                'monitoring_base_url' => $setting->monitoring_base_url,
                'has_api_token' => filled($setting->api_token_encrypted),
                'has_public_key' => filled($setting->public_key_pem),
                'signing_kid' => $setting->signing_kid,
                'license_status' => $setting->license_status,
                'active_plan_type' => $setting->active_plan_type,
                'local_balance' => $setting->local_balance,
                'expires_at' => $setting->expires_at?->toIso8601String(),
                'last_applied_sequence_no' => $setting->last_applied_sequence_no,
                'allow_partial_payment' => $setting->allow_partial_payment,
                'require_counseling_clearance_for_rapor' => $setting->require_counseling_clearance_for_rapor,
            ],
            'print_eligibility' => $service->evaluatePrintEligibility(),
            'pending_outbox_count' => SyncOutbox::whereIn('status', ['pending', 'failed'])->count(),
        ]);
    }

    public function updateConfig(Request $request, LicenseService $service): JsonResponse
    {
        $data = $request->validate([
            'school_name' => ['sometimes', 'string', 'max:160'],
            'npsn' => ['nullable', 'string', 'max:20'],
            'installation_uid' => ['sometimes', 'string', 'max:80'],
            'connectivity_mode' => ['sometimes', Rule::in(['offline', 'online'])],
            'monitoring_base_url' => ['nullable', 'url', 'max:255'],
            'public_key_pem' => ['nullable', 'string', 'max:4000'],
            'api_token' => ['nullable', 'string', 'max:255'],
            'allow_partial_payment' => ['sometimes', 'boolean'],
            'require_counseling_clearance_for_rapor' => ['sometimes', 'boolean'],
        ]);

        $setting = $service->currentSetting();
        $payload = [];
        foreach (['school_name', 'npsn', 'installation_uid', 'connectivity_mode', 'monitoring_base_url', 'public_key_pem', 'allow_partial_payment', 'require_counseling_clearance_for_rapor'] as $key) {
            if (array_key_exists($key, $data)) {
                $payload[$key] = $data[$key];
            }
        }
        if (! empty($data['api_token'])) {
            $payload['api_token_encrypted'] = Crypt::encryptString(trim($data['api_token']));
        }

        $setting->update($payload);

        return $this->status($service);
    }

    public function requestCode(LicenseService $service): JsonResponse
    {
        return response()->json([
            'request_code' => $service->generateRequestCode(),
        ]);
    }

    public function applyOfflineSecret(Request $request, LicenseService $service): JsonResponse
    {
        $data = $request->validate([
            'signed_payload' => ['required', 'string', 'max:8000'],
            'public_key_pem' => ['nullable', 'string', 'max:4000'],
        ]);

        $service->applySignedPayload($data['signed_payload'], $data['public_key_pem'] ?? null);

        return $this->status($service);
    }

    public function claimOnline(Request $request, LicenseService $service): JsonResponse
    {
        $data = $request->validate([
            'claim_token' => ['required', 'string', 'max:255'],
        ]);

        $service->claimOnline($data['claim_token']);

        return $this->status($service);
    }

    public function syncOutbox(LicenseService $service): JsonResponse
    {
        return response()->json([
            'sync_result' => $service->syncPendingOutbox(),
            'print_eligibility' => $service->evaluatePrintEligibility(),
        ]);
    }

    public function ledgers(): JsonResponse
    {
        return response()->json([
            'ledgers' => LocalUsageLedger::orderByDesc('id')->limit(100)->get(),
            'outbox' => SyncOutbox::orderByDesc('id')->limit(50)->get(),
        ]);
    }
}
