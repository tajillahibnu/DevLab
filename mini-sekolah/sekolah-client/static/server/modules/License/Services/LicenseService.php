<?php

namespace Modules\License\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\License\Models\InstallationSetting;
use Modules\License\Models\LocalUsageLedger;
use Modules\License\Models\SyncOutbox;

class LicenseService
{
    public function currentSetting(): InstallationSetting
    {
        return InstallationSetting::firstOrCreate(
            ['id' => 1],
            [
                'school_name' => 'SMA Negeri 1 Harapan Bangsa',
                'npsn' => '20109901',
                'installation_uid' => 'SCH-' . Str::upper(Str::random(10)),
                'connectivity_mode' => 'offline',
                'license_status' => 'unactivated',
                'last_monotonic_ts' => now()->timestamp,
                'allow_partial_payment' => true,
                'require_counseling_clearance_for_rapor' => false,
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
                    'public_key_pem' => ['Public key ES256 dari monitoring-sekolah belum dikonfigurasi.'],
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
                    'signed_payload' => ['Payload aktivasi bukan untuk installation_uid server sekolah ini.'],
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
                    'reference_code' => null,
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
                    'reference_code' => null,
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
                'monitoring_base_url' => ['URL server monitoring-sekolah belum dikonfigurasi.'],
            ]);
        }

        $endpoint = rtrim($setting->monitoring_base_url, '/') . '/api/client/claim';
        $response = Http::acceptJson()->post($endpoint, [
            'claim_token' => $claimToken,
            'installation_uid' => $setting->installation_uid,
        ]);

        if (! $response->successful()) {
            $msg = $response->json('message') ?: 'Gagal claim aktivasi online.';
            throw ValidationException::withMessages(['claim_token' => [$msg]]);
        }

        $body = $response->json();

        return $this->applySignedPayload($body['signed_payload'], $body['public_key_pem'] ?? null);
    }

    /**
     * Idempotent usage deduction when a student rapor/document is finalized.
     *
     * @return array{deducted: bool, remaining_balance: int, synced_remote: bool}
     */
    public function consumeUsageForReference(string $referenceCode, string $note = 'Finalisasi rapor / layanan resmi siswa'): array
    {
        $result = DB::transaction(function () use ($referenceCode, $note): array {
            /** @var InstallationSetting $setting */
            $setting = InstallationSetting::lockForUpdate()->findOrFail($this->currentSetting()->id);

            if ($setting->active_plan_type !== 'balance') {
                return [
                    'deducted' => false,
                    'remaining_balance' => $setting->local_balance,
                    'outbox_id' => null,
                ];
            }

            $existing = LocalUsageLedger::where('reference_code', $referenceCode)
                ->where('event_type', 'deduct')
                ->first();

            if ($existing) {
                return [
                    'deducted' => false,
                    'remaining_balance' => $setting->local_balance,
                    'outbox_id' => null,
                ];
            }

            if ($setting->local_balance <= 0) {
                return [
                    'deducted' => false,
                    'remaining_balance' => 0,
                    'outbox_id' => null,
                ];
            }

            $before = $setting->local_balance;
            $after = $before - 1;

            LocalUsageLedger::create([
                'reference_code' => $referenceCode,
                'event_type' => 'deduct',
                'delta' => -1,
                'balance_before' => $before,
                'balance_after' => $after,
                'note' => $note,
                'created_at' => now(),
            ]);

            $setting->update([
                'local_balance' => $after,
                'license_status' => $after === 0 ? 'expired' : 'active',
                'last_monotonic_ts' => max($setting->last_monotonic_ts, now()->timestamp),
            ]);

            $outbox = SyncOutbox::create([
                'event_type' => 'deduct_usage',
                'reference_code' => $referenceCode,
                'payload' => [
                    'installation_uid' => $setting->installation_uid,
                    'usage_ref' => $referenceCode,
                    'note' => $note,
                ],
                'status' => 'pending',
            ]);

            return [
                'deducted' => true,
                'remaining_balance' => $after,
                'outbox_id' => $outbox->id,
            ];
        });

        $syncedRemote = false;
        if ($result['outbox_id']) {
            $outbox = SyncOutbox::find($result['outbox_id']);
            if ($outbox) {
                $syncedRemote = $this->trySendOutboxItem($outbox);
            }
        }

        return [
            'deducted' => $result['deducted'],
            'remaining_balance' => $result['remaining_balance'],
            'synced_remote' => $syncedRemote,
        ];
    }

    /**
     * @return array{synced: int, failed: int, pending: int}
     */
    public function syncPendingOutbox(): array
    {
        $items = SyncOutbox::whereIn('status', ['pending', 'failed'])->orderBy('id')->get();
        $synced = 0;
        $failed = 0;

        foreach ($items as $item) {
            if ($this->trySendOutboxItem($item)) {
                $synced++;
            } else {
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
     * @return array{
     *   allowed: bool,
     *   status: string,
     *   reason: string|null,
     *   plan_type: string|null,
     *   local_balance: int,
     *   expires_at: string|null,
     *   connectivity_mode: string
     * }
     */
    public function evaluatePrintEligibility(): array
    {
        $setting = $this->currentSetting();
        $nowTs = now()->timestamp;

        if ($setting->license_status === 'unactivated') {
            return $this->eligibilityPayload($setting, false, 'unactivated', 'Lisensi sekolah belum diaktivasi. Seluruh fitur cetak dikunci.');
        }

        if ($setting->license_status === 'revoked') {
            return $this->eligibilityPayload($setting, false, 'revoked', 'Lisensi dicabut oleh pengelola. Fitur cetak dikunci.');
        }

        if ($setting->last_monotonic_ts > 0 && $nowTs + 300 < $setting->last_monotonic_ts) {
            return $this->eligibilityPayload($setting, false, 'clock_tampered', 'Jam sistem terdeteksi mundur. Fitur cetak dikunci untuk perlindungan lisensi.');
        }

        if ($nowTs > $setting->last_monotonic_ts) {
            $setting->update(['last_monotonic_ts' => $nowTs]);
        }

        if ($setting->active_plan_type === 'monthly') {
            if (! $setting->expires_at || $setting->expires_at->isPast()) {
                $setting->update(['license_status' => 'expired']);

                return $this->eligibilityPayload($setting, false, 'expired', 'Masa kontrak aktif sekolah telah berakhir. Fitur cetak dikunci.');
            }

            return $this->eligibilityPayload($setting, true, 'active', null);
        }

        if ($setting->active_plan_type === 'balance') {
            if ($setting->local_balance <= 0) {
                $setting->update(['license_status' => 'expired']);

                return $this->eligibilityPayload($setting, false, 'balance_exhausted', 'Saldo kuota sekolah habis (0). Fitur cetak dikunci.');
            }

            return $this->eligibilityPayload($setting, true, 'active', null);
        }

        return $this->eligibilityPayload($setting, false, 'invalid', 'Status paket lisensi sekolah tidak valid.');
    }

    /**
     * @return array{
     *   allowed: bool,
     *   status: string,
     *   reason: string|null,
     *   plan_type: string|null,
     *   local_balance: int,
     *   expires_at: string|null,
     *   connectivity_mode: string
     * }
     */
    private function eligibilityPayload(InstallationSetting $setting, bool $allowed, string $status, ?string $reason): array
    {
        return [
            'allowed' => $allowed,
            'status' => $status,
            'reason' => $reason,
            'plan_type' => $setting->active_plan_type,
            'local_balance' => (int) $setting->local_balance,
            'expires_at' => $setting->expires_at?->toIso8601String(),
            'connectivity_mode' => $setting->connectivity_mode,
        ];
    }

    private function trySendOutboxItem(SyncOutbox $item): bool
    {
        $setting = $this->currentSetting();
        if ($setting->connectivity_mode !== 'online' || blank($setting->monitoring_base_url) || blank($setting->api_token_encrypted)) {
            return false;
        }

        try {
            $token = Crypt::decryptString($setting->api_token_encrypted);
            $url = rtrim($setting->monitoring_base_url, '/') . '/api/client/deduct-usage';
            $response = Http::withToken($token)->acceptJson()->timeout(5)->post($url, $item->payload);

            if ($response->successful()) {
                $item->update([
                    'status' => 'synced',
                    'attempts' => $item->attempts + 1,
                    'last_error' => null,
                    'synced_at' => now(),
                ]);

                return true;
            }

            $item->update([
                'status' => 'failed',
                'attempts' => $item->attempts + 1,
                'last_error' => $response->body(),
            ]);

            return false;
        } catch (\Throwable $e) {
            $item->update([
                'status' => 'failed',
                'attempts' => $item->attempts + 1,
                'last_error' => $e->getMessage(),
            ]);

            return false;
        }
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

        $header = json_decode($this->base64UrlDecode($encodedHeader) ?? '', true);
        $claims = json_decode($this->base64UrlDecode($encodedPayload) ?? '', true);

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
