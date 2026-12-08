<?php

namespace Modules\License\Controllers;

use App\Http\Controllers\Controller;

use Modules\License\Models\LocalUsageLedger;
use Modules\License\Models\SyncOutbox;
use Modules\His\Services\ClinicalAuditService;
use Modules\License\Services\LicenseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;

class LicenseController extends Controller
{
    public function status(LicenseService $license): JsonResponse
    {
        $setting = $license->currentSetting();
        $eligibility = $license->checkPrintEligibility();

        return response()->json([
            'setting' => $setting,
            'print_eligibility' => $eligibility,
            'outbox_pending' => SyncOutbox::whereIn('status', ['pending', 'failed'])->count(),
        ]);
    }

    public function updateConfig(Request $request, LicenseService $license, ClinicalAuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'facility_name' => ['sometimes', 'string', 'max:160'],
            'installation_uid' => ['sometimes', 'string', 'max:80'],
            'connectivity_mode' => ['sometimes', Rule::in(['offline', 'online'])],
            'monitoring_base_url' => ['nullable', 'url', 'max:255'],
            'api_token' => ['nullable', 'string', 'max:255'],
            'public_key_pem' => ['nullable', 'string', 'max:4000'],
        ]);

        $setting = $license->currentSetting();
        $payload = collect($data)->except(['api_token'])->toArray();
        if (! empty($data['api_token'])) {
            $payload['api_token_encrypted'] = Crypt::encryptString(trim($data['api_token']));
        }

        $setting->update($payload);
        $audit->record($request->user(), 'license.config_updated', 'InstallationSetting', $setting->id, 'Memperbarui konfigurasi instalasi SIMRS', null, $request);

        return response()->json(['setting' => $setting->fresh()]);
    }

    public function requestCode(LicenseService $license): JsonResponse
    {
        return response()->json([
            'request_code' => $license->generateRequestCode(),
            'installation_uid' => $license->currentSetting()->installation_uid,
        ]);
    }

    public function applyOfflineSecret(Request $request, LicenseService $license, ClinicalAuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'signed_payload' => ['required', 'string'],
            'public_key_pem' => ['nullable', 'string'],
        ]);

        $setting = $license->applySignedPayload($data['signed_payload'], $data['public_key_pem'] ?? null);
        $audit->record($request->user(), 'license.activated_offline', 'InstallationSetting', $setting->id, "Aktivasi offline berhasil (seq #{$setting->last_applied_sequence_no})", null, $request);

        return response()->json([
            'setting' => $setting,
            'print_eligibility' => $license->checkPrintEligibility(),
        ]);
    }

    public function claimOnline(Request $request, LicenseService $license, ClinicalAuditService $audit): JsonResponse
    {
        $data = $request->validate([
            'claim_token' => ['required', 'string'],
        ]);

        $setting = $license->claimOnline($data['claim_token']);
        $audit->record($request->user(), 'license.claimed_online', 'InstallationSetting', $setting->id, "Claim online berhasil (seq #{$setting->last_applied_sequence_no})", null, $request);

        return response()->json([
            'setting' => $setting,
            'print_eligibility' => $license->checkPrintEligibility(),
        ]);
    }

    public function syncOutbox(LicenseService $license): JsonResponse
    {
        $result = $license->flushOutbox();

        return response()->json([
            'sync_result' => $result,
            'outbox' => SyncOutbox::orderByDesc('id')->limit(30)->get(),
        ]);
    }

    public function ledgers(): JsonResponse
    {
        return response()->json([
            'ledgers' => LocalUsageLedger::orderByDesc('id')->limit(50)->get(),
            'outbox' => SyncOutbox::orderByDesc('id')->limit(30)->get(),
        ]);
    }
}
