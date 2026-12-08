<?php

namespace Modules\License\Services;

use Modules\His\Models\Encounter;
use Modules\License\Models\InstallationSetting;
use Modules\License\Models\LocalUsageLedger;
use Modules\License\Models\SyncOutbox;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LicenseService
{
    public function currentSetting(): InstallationSetting
    {
        return InstallationSetting::firstOrCreate(
            ['id' => 1],
            [
                'facility_name' => 'Klinik / Rumah Sakit Lokal',
                'installation_uid' => 'INST-' . Str::upper(Str::random(10)),
                'connectivity_mode' => 'offline',
                'license_status' => 'unactivated',
                'last_monotonic_ts' => now()->timestamp,
                'require_initial_assessment_before_soap' => false,
                'stock_allocation_strategy' => 'fefo',
                'require_pharmacy_verification' => true,
                'default_embalase_fee_idr' => 2000,
                'default_racikan_fee_idr' => 5000,
                'allow_partial_payment' => true,
            ]
        );
    }

    public function generateRequestCode(): string
    {
        $setting = $this->currentSetting();
        $payload = [
            'installation_uid' => $setting->installation_uid,
            'connectivity_mode' => $setting->connectivity_mode,
            'nonce' => Str::uuid()->toString(),
            'reported_remaining_balance' => $setting->local_balance,
            'last_sequence_no' => $setting->last_applied_sequence_no,
            'generated_at' => now()->toIso8601String(),
        ];

        return $this->base64UrlEncode(json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    public function applySignedPayload(string $signedPayload, ?string $publicKeyPemOverride = null): InstallationSetting
    {
        return DB::transaction(function () use ($signedPayload, $publicKeyPemOverride): InstallationSetting {
            /** @var InstallationSetting $setting */
            $setting = InstallationSetting::lockForUpdate()->findOrFail($this->currentSetting()->id);
            $publicKeyPem = trim((string) ($publicKeyPemOverride ?: $setting->public_key_pem));

            if ($publicKeyPem === '') {
                throw ValidationException::withMessages([
                    'public_key_pem' => ['Public key ES256 dari monitoring-simrs belum dikonfigurasi.'],
                ]);
            }

            $verified = $this->verifyEs256Token($signedPayload, $publicKeyPem);
            if (! $verified) {
                throw ValidationException::withMessages([
                    'signed_payload' => ['Tanda tangan digital payload aktivasi tidak valid atau telah dimodifikasi.'],
                ]);
            }

            $claims = $verified['claims'];
            $header = $verified['header'];

            if (($claims['sub'] ?? null) !== $setting->installation_uid) {
                throw ValidationException::withMessages([
                    'signed_payload' => ['Payload aktivasi bukan untuk installation_uid server ini.'],
                ]);
            }

            $seq = (int) ($claims['seq'] ?? 0);
            if ($seq <= $setting->last_applied_sequence_no) {
                throw ValidationException::withMessages([
                    'signed_payload' => ["Payload aktivasi kedaluwarsa/replay (seq #{$seq} <= #{$setting->last_applied_sequence_no})."],
                ]);
            }

            $plan = (string) ($claims['plan'] ?? '');
            if ($setting->connectivity_mode === 'offline' && $plan === 'balance') {
                throw ValidationException::withMessages([
                    'signed_payload' => ['Instalasi mode offline hanya dapat menerima paket kontrak masa berlaku.'],
                ]);
            }

            $expiresAt = ! empty($claims['exp']) ? now()->setTimestamp((int) $claims['exp']) : null;
            if ($expiresAt && $expiresAt->isPast()) {
                throw ValidationException::withMessages([
                    'signed_payload' => ['Masa berlaku payload aktivasi ini sudah habis.'],
                ]);
            }

            $previousBalance = $setting->local_balance;
            $newBalance = $plan === 'balance' ? max(0, (int) ($claims['quota'] ?? 0)) : 0;

            if ($previousBalance > 0) {
                LocalUsageLedger::create([
                    'encounter_id' => null,
                    'event_type' => 'reset',
                    'delta' => -$previousBalance,
                    'balance_before' => $previousBalance,
                    'balance_after' => 0,
                    'note' => "Reset saldo lama sebelum aktivasi seq #{$seq}",
                    'created_at' => now(),
                ]);
            }

            if ($plan === 'balance') {
                LocalUsageLedger::create([
                    'encounter_id' => null,
                    'event_type' => 'grant',
                    'delta' => $newBalance,
                    'balance_before' => 0,
                    'balance_after' => $newBalance,
                    'note' => "Aktivasi paket {$claims['package_code']} (seq #{$seq})",
                    'created_at' => now(),
                ]);
            }

            $nowTs = max($setting->last_monotonic_ts, now()->timestamp);

            $setting->update([
                'public_key_pem' => $publicKeyPem,
                'signing_kid' => $header['kid'] ?? null,
                'license_status' => 'active',
                'active_plan_type' => $plan,
                'local_balance' => $newBalance,
                'expires_at' => $expiresAt,
                'last_applied_sequence_no' => $seq,
                'last_monotonic_ts' => $nowTs,
                'last_signed_payload' => trim($signedPayload),
            ]);

            return $setting->fresh();
        });
    }

    public function claimOnline(string $claimToken): InstallationSetting
    {
        $setting = $this->currentSetting();
        if (blank($setting->monitoring_base_url)) {
            throw ValidationException::withMessages([
                'monitoring_base_url' => ['URL server monitoring-simrs belum diatur.'],
            ]);
        }

        $baseUrl = rtrim($setting->monitoring_base_url, '/');
        $response = Http::timeout(8)->acceptJson()->post("{$baseUrl}/api/client/claim", [
            'claim_token' => trim($claimToken),
            'installation_uid' => $setting->installation_uid,
        ]);

        if (! $response->successful()) {
            $msg = $response->json('message')
                ?? collect($response->json('errors') ?? [])->flatten()->first()
                ?? 'Gagal melakukan claim online ke monitoring-simrs.';
            throw ValidationException::withMessages(['claim_token' => [$msg]]);
        }

        $data = $response->json();

        return $this->applySignedPayload(
            (string) ($data['signed_payload'] ?? ''),
            $data['public_key_pem'] ?? null,
        );
    }

    /**
     * Record idempotent usage when a doctor finalizes SOAP & updates medical record.
     */
    public function handleSoapFinalized(Encounter $encounter): void
    {
        $setting = $this->currentSetting();

        // Only balance plans deduct per encounter (and only in online mode)
        if ($setting->license_status !== 'active' || $setting->active_plan_type !== 'balance') {
            return;
        }

        $shouldSyncOnline = false;

        DB::transaction(function () use ($encounter, $setting, &$shouldSyncOnline): void {
            /** @var Encounter $lockedEncounter */
            $lockedEncounter = Encounter::lockForUpdate()->findOrFail($encounter->id);
            if ($lockedEncounter->balance_deducted_at !== null) {
                return;
            }

            if (LocalUsageLedger::where('encounter_id', $lockedEncounter->id)->exists()) {
                return;
            }

            /** @var InstallationSetting $lockedSetting */
            $lockedSetting = InstallationSetting::lockForUpdate()->findOrFail($setting->id);
            $before = $lockedSetting->local_balance;
            $after = max(0, $before - 1);

            LocalUsageLedger::create([
                'encounter_id' => $lockedEncounter->id,
                'event_type' => 'deduct_encounter',
                'delta' => $before > 0 ? -1 : 0,
                'balance_before' => $before,
                'balance_after' => $after,
                'note' => "Finalisasi SOAP kunjungan {$lockedEncounter->encounter_no}",
                'created_at' => now(),
            ]);

            $lockedSetting->update([
                'local_balance' => $after,
                'license_status' => $after === 0 ? 'expired' : 'active',
            ]);

            $lockedEncounter->update([
                'balance_deducted_at' => now(),
            ]);

            if ($lockedSetting->connectivity_mode === 'online' && ! blank($lockedSetting->monitoring_base_url) && ! blank($lockedSetting->api_token_encrypted)) {
                SyncOutbox::firstOrCreate(
                    ['idempotency_key' => $lockedEncounter->encounter_no],
                    [
                        'event_type' => 'deduct_encounter',
                        'payload' => [
                            'installation_uid' => $lockedSetting->installation_uid,
                            'encounter_ref' => $lockedEncounter->encounter_no,
                            'note' => 'Pemotongan saldo saat SOAP & rekam medis diselesaikan.',
                        ],
                        'status' => 'pending',
                    ]
                );
                $shouldSyncOnline = true;
            }
        });

        if ($shouldSyncOnline) {
            $this->flushOutbox();
        }
    }

    /**
     * Best-effort synchronization of pending balance deductions to monitoring-simrs.
     *
     * @return array{synced: int, failed: int, pending: int}
     */
    public function flushOutbox(): array
    {
        $setting = $this->currentSetting();
        if (blank($setting->monitoring_base_url) || blank($setting->api_token_encrypted)) {
            return ['synced' => 0, 'failed' => 0, 'pending' => SyncOutbox::where('status', 'pending')->count()];
        }

        $baseUrl = rtrim($setting->monitoring_base_url, '/');
        $token = Crypt::decryptString($setting->api_token_encrypted);
        $items = SyncOutbox::whereIn('status', ['pending', 'failed'])->orderBy('id')->limit(20)->get();

        $synced = 0;
        $failed = 0;

        foreach ($items as $item) {
            try {
                $response = Http::timeout(3)
                    ->withToken($token)
                    ->acceptJson()
                    ->post("{$baseUrl}/api/client/deduct-encounter", $item->payload);

                if ($response->successful()) {
                    $item->update([
                        'status' => 'synced',
                        'attempts' => $item->attempts + 1,
                        'last_error' => null,
                        'synced_at' => now(),
                    ]);
                    $synced++;
                } else {
                    $item->update([
                        'status' => 'failed',
                        'attempts' => $item->attempts + 1,
                        'last_error' => $response->body(),
                    ]);
                    $failed++;
                }
            } catch (\Throwable $e) {
                $item->update([
                    'status' => 'failed',
                    'attempts' => $item->attempts + 1,
                    'last_error' => $e->getMessage(),
                ]);
                $failed++;
            }
        }

        return [
            'synced' => $synced,
            'failed' => $failed,
            'pending' => SyncOutbox::whereIn('status', ['pending', 'failed'])->count(),
        ];
    }

    /**
     * Server-side Print Lock Gate.
     *
     * @return array{allowed: bool, reason: string|null, status: string, plan_type: string|null, local_balance: int, expires_at: string|null, connectivity_mode: string}
     */
    public function checkPrintEligibility(): array
    {
        $setting = $this->currentSetting();
        $nowTs = now()->timestamp;

        // Detect OS clock rollback (tolerance 60 seconds)
        if ($setting->last_monotonic_ts > 0 && ($nowTs + 60) < $setting->last_monotonic_ts) {
            return [
                'allowed' => false,
                'reason' => 'Terdeteksi jam server dimundurkan (clock rollback). Sistem cetak dikunci demi integritas lisensi.',
                'status' => 'clock_tampered',
                'plan_type' => $setting->active_plan_type,
                'local_balance' => $setting->local_balance,
                'expires_at' => $setting->expires_at?->toIso8601String(),
                'connectivity_mode' => $setting->connectivity_mode,
            ];
        }

        if ($nowTs > $setting->last_monotonic_ts) {
            $setting->update(['last_monotonic_ts' => $nowTs]);
        }

        if ($setting->license_status !== 'active') {
            return [
                'allowed' => false,
                'reason' => "Sistem cetak terkunci karena status lisensi: {$setting->license_status}.",
                'status' => $setting->license_status,
                'plan_type' => $setting->active_plan_type,
                'local_balance' => $setting->local_balance,
                'expires_at' => $setting->expires_at?->toIso8601String(),
                'connectivity_mode' => $setting->connectivity_mode,
            ];
        }

        if ($setting->active_plan_type === 'monthly') {
            if ($setting->expires_at && $setting->expires_at->isPast()) {
                $setting->update(['license_status' => 'expired']);

                return [
                    'allowed' => false,
                    'reason' => 'Masa berlaku kontrak bulanan telah habis. Perbarui aktivasi untuk membuka cetak.',
                    'status' => 'expired',
                    'plan_type' => 'monthly',
                    'local_balance' => $setting->local_balance,
                    'expires_at' => $setting->expires_at->toIso8601String(),
                    'connectivity_mode' => $setting->connectivity_mode,
                ];
            }

            return [
                'allowed' => true,
                'reason' => null,
                'status' => 'active',
                'plan_type' => 'monthly',
                'local_balance' => $setting->local_balance,
                'expires_at' => $setting->expires_at?->toIso8601String(),
                'connectivity_mode' => $setting->connectivity_mode,
            ];
        }

        if ($setting->active_plan_type === 'balance') {
            if ($setting->local_balance <= 0) {
                return [
                    'allowed' => false,
                    'reason' => 'Saldo kunjungan habis (0). Sistem cetak dikunci sampai top-up saldo diaktivasi.',
                    'status' => 'expired',
                    'plan_type' => 'balance',
                    'local_balance' => 0,
                    'expires_at' => null,
                    'connectivity_mode' => $setting->connectivity_mode,
                ];
            }

            return [
                'allowed' => true,
                'reason' => null,
                'status' => 'active',
                'plan_type' => 'balance',
                'local_balance' => $setting->local_balance,
                'expires_at' => null,
                'connectivity_mode' => $setting->connectivity_mode,
            ];
        }

        return [
            'allowed' => false,
            'reason' => 'Paket lisensi belum aktif.',
            'status' => $setting->license_status,
            'plan_type' => $setting->active_plan_type,
            'local_balance' => $setting->local_balance,
            'expires_at' => null,
            'connectivity_mode' => $setting->connectivity_mode,
        ];
    }

    /**
     * @return array{header: array<string, mixed>, claims: array<string, mixed>}|null
     */
    private function verifyEs256Token(string $token, string $publicKeyPem): ?array
    {
        $parts = explode('.', trim($token));
        if (count($parts) !== 3) {
            return null;
        }

        [$encodedHeader, $encodedPayload, $encodedSig] = $parts;
        $signature = $this->base64UrlDecode($encodedSig);
        if ($signature === null) {
            return null;
        }

        $signingInput = $encodedHeader . '.' . $encodedPayload;
        if (openssl_verify($signingInput, $signature, $publicKeyPem, OPENSSL_ALGO_SHA256) !== 1) {
            return null;
        }

        $headerJson = $this->base64UrlDecode($encodedHeader);
        $payloadJson = $this->base64UrlDecode($encodedPayload);
        if ($headerJson === null || $payloadJson === null) {
            return null;
        }

        $header = json_decode($headerJson, true);
        $claims = json_decode($payloadJson, true);

        if (! is_array($header) || ! is_array($claims)) {
            return null;
        }

        return ['header' => $header, 'claims' => $claims];
    }

    private function base64UrlEncode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $encoded): ?string
    {
        $padded = strtr($encoded, '-_', '+/');
        $mod = strlen($padded) % 4;
        if ($mod > 0) {
            $padded .= str_repeat('=', 4 - $mod);
        }

        $decoded = base64_decode($padded, true);

        return $decoded === false ? null : $decoded;
    }
}
