<?php

namespace Modules\License\Services;

use Modules\Audit\Services\AuditService;

use Modules\License\Models\Activation;
use Modules\Billing\Models\BalanceLedger;
use Modules\Client\Models\Installation;
use Modules\Billing\Models\Order;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ActivationService
{
    public function __construct(
        private readonly CryptoSigningService $crypto,
        private readonly AuditService $audit,
    ) {}

    /**
     * Issue a signed activation for a verified order.
     *
     * @param  array{
     *   order_id: int,
     *   channel: string,
     *   request_code_raw?: string|null,
     *   remaining_balance_handling_note?: string|null
     * }  $input
     * @return array{activation: Activation, claim_token: string|null}
     */
    public function issue(array $input, User $operator, ?Request $request = null): array
    {
        return DB::transaction(function () use ($input, $operator, $request): array {
            /** @var Order $order */
            $order = Order::with(['package', 'organization'])->lockForUpdate()->findOrFail($input['order_id']);
            /** @var Installation $installation */
            $installation = Installation::lockForUpdate()->findOrFail($order->installation_id);
            $package = $order->package;

            if ($order->payment_status !== 'verified') {
                throw ValidationException::withMessages([
                    'order_id' => ['Order harus berstatus verified oleh finance/admin sebelum diterbitkan aktivasi.'],
                ]);
            }

            if ($installation->connectivity_mode === 'offline' && $package->billing_mode === 'balance') {
                throw ValidationException::withMessages([
                    'order_id' => ['Instalasi mode offline hanya dapat menggunakan paket kontrak masa berlaku, bukan paket saldo.'],
                ]);
            }

            if ($installation->connectivity_mode === 'offline' && $input['channel'] === 'online_link') {
                throw ValidationException::withMessages([
                    'channel' => ['Instalasi mode offline hanya mendukung jalur offline_secret.'],
                ]);
            }

            $parsedRequest = $this->parseRequestCode($input['request_code_raw'] ?? null, $installation);

            $previousBalance = (int) $installation->current_balance;
            $reportedBalance = $parsedRequest['reported_remaining_balance'];
            $effectiveRemainingToClear = max($previousBalance, (int) ($reportedBalance ?? 0));

            if ($effectiveRemainingToClear > 0 && blank($input['remaining_balance_handling_note'] ?? null)) {
                throw ValidationException::withMessages([
                    'remaining_balance_handling_note' => [
                        "Instalasi masih memiliki sisa saldo ({$effectiveRemainingToClear}). Wajib isi catatan penanganan saldo sisa sebelum aktivasi baru.",
                    ],
                ]);
            }

            // Reset remaining balance & log history before applying new package
            if ($effectiveRemainingToClear > 0 || ! blank($input['remaining_balance_handling_note'] ?? null)) {
                BalanceLedger::create([
                    'installation_id' => $installation->id,
                    'activation_id' => null,
                    'event_type' => 'reset_forfeited',
                    'delta' => -$previousBalance,
                    'balance_before' => $previousBalance,
                    'balance_after' => 0,
                    'handling_note' => trim((string) $input['remaining_balance_handling_note']),
                    'actor_id' => $operator->id,
                    'created_at' => now(),
                ]);
            }

            $nextSeq = $installation->last_sequence_no + 1;
            $validFrom = now();
            $expiresAt = $package->billing_mode === 'monthly'
                ? $validFrom->copy()->addDays((int) $package->duration_days)
                : null;

            $signingKey = $this->crypto->ensureActiveKey($operator);

            $claims = [
                'iss' => 'monitoring-simrs',
                'sub' => $installation->installation_uid,
                'org' => $order->organization->code,
                'order' => $order->order_number,
                'seq' => $nextSeq,
                'nonce' => $parsedRequest['nonce'] ?? Str::uuid()->toString(),
                'mode' => $installation->connectivity_mode,
                'plan' => $package->billing_mode,
                'package_code' => $package->code,
                'quota' => $package->billing_mode === 'balance' ? (int) $package->quota_amount : null,
                'iat' => $validFrom->timestamp,
                'nbf' => $validFrom->timestamp,
                'exp' => $expiresAt?->timestamp,
            ];

            $signedPayload = $this->crypto->signPayload($claims, $signingKey);

            $plainClaimToken = $input['channel'] === 'online_link'
                ? 'clm_' . Str::random(40)
                : null;

            $activation = Activation::create([
                'activation_code' => 'ACT-' . now()->format('Ymd') . '-' . Str::upper(Str::random(6)),
                'order_id' => $order->id,
                'installation_id' => $installation->id,
                'package_id' => $package->id,
                'signing_key_id' => $signingKey->id,
                'sequence_no' => $nextSeq,
                'channel' => $input['channel'],
                'request_code_raw' => $input['request_code_raw'] ?? null,
                'request_nonce' => $claims['nonce'],
                'reported_remaining_balance' => $reportedBalance,
                'signed_payload' => $signedPayload,
                'claim_token_hash' => $plainClaimToken ? hash('sha256', $plainClaimToken) : null,
                'claim_token_encrypted' => $plainClaimToken ? Crypt::encryptString($plainClaimToken) : null,
                'status' => 'issued',
                'issued_by' => $operator->id,
                'valid_from' => $validFrom,
                'expires_at' => $expiresAt,
            ]);

            $newBalance = $package->billing_mode === 'balance' ? (int) $package->quota_amount : 0;

            if ($package->billing_mode === 'balance') {
                BalanceLedger::create([
                    'installation_id' => $installation->id,
                    'activation_id' => $activation->id,
                    'event_type' => 'grant',
                    'delta' => $newBalance,
                    'balance_before' => 0,
                    'balance_after' => $newBalance,
                    'handling_note' => "Aktivasi paket {$package->code} ({$order->order_number})",
                    'actor_id' => $operator->id,
                    'created_at' => now(),
                ]);
            }

            $installation->update([
                'license_status' => 'active',
                'active_plan_type' => $package->billing_mode,
                'current_balance' => $newBalance,
                'expires_at' => $expiresAt,
                'last_sequence_no' => $nextSeq,
            ]);

            $this->audit->record(
                $operator,
                'activation.issued',
                'Activation',
                $activation->id,
                "Menerbitkan aktivasi {$activation->activation_code} ({$input['channel']}) untuk {$installation->name}",
                [
                    'order_number' => $order->order_number,
                    'sequence_no' => $nextSeq,
                    'billing_mode' => $package->billing_mode,
                    'previous_balance_cleared' => $effectiveRemainingToClear,
                ],
                $request,
            );

            return [
                'activation' => $activation->load(['order', 'installation.organization', 'package', 'signingKey', 'issuer']),
                'claim_token' => $plainClaimToken,
            ];
        });
    }

    public function claimOnline(string $claimToken, string $installationUid, ?Request $request = null): Activation
    {
        return DB::transaction(function () use ($claimToken, $installationUid, $request): Activation {
            $tokenHash = hash('sha256', trim($claimToken));
            /** @var Activation|null $activation */
            $activation = Activation::with(['installation', 'package', 'signingKey'])
                ->where('claim_token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if (! $activation || $activation->installation->installation_uid !== $installationUid) {
                throw ValidationException::withMessages([
                    'claim_token' => ['Token/link aktivasi tidak valid atau tidak cocok dengan installation_uid.'],
                ]);
            }

            if ($activation->status === 'revoked') {
                throw ValidationException::withMessages([
                    'claim_token' => ['Aktivasi ini telah dicabut.'],
                ]);
            }

            if ($activation->status === 'claimed') {
                throw ValidationException::withMessages([
                    'claim_token' => ['Link aktivasi ini sudah pernah di-claim sebelumnya.'],
                ]);
            }

            if ($activation->expires_at && $activation->expires_at->isPast()) {
                $activation->update(['status' => 'expired']);
                throw ValidationException::withMessages([
                    'claim_token' => ['Masa berlaku aktivasi telah habis.'],
                ]);
            }

            $activation->update([
                'status' => 'claimed',
                'claimed_at' => now(),
            ]);

            $activation->installation->update([
                'last_seen_at' => now(),
                'license_status' => 'active',
            ]);

            $this->audit->record(
                $request?->user(),
                'activation.claimed_online',
                'Activation',
                $activation->id,
                "Aktivasi {$activation->activation_code} di-claim oleh instalasi {$installationUid}",
                ['installation_uid' => $installationUid],
                $request,
            );

            return $activation->fresh(['installation.organization', 'package', 'signingKey']);
        });
    }

    public function revoke(Activation $activation, string $reason, User $actor, ?Request $request = null): Activation
    {
        return DB::transaction(function () use ($activation, $reason, $actor, $request): Activation {
            /** @var Activation $locked */
            $locked = Activation::lockForUpdate()->findOrFail($activation->id);

            if ($locked->status === 'revoked') {
                return $locked;
            }

            $locked->update([
                'status' => 'revoked',
                'revoked_at' => now(),
                'revoke_reason' => $reason,
            ]);

            $installation = Installation::lockForUpdate()->findOrFail($locked->installation_id);
            if ($installation->last_sequence_no === $locked->sequence_no) {
                $installation->update(['license_status' => 'revoked']);
            }

            $this->audit->record(
                $actor,
                'activation.revoked',
                'Activation',
                $locked->id,
                "Mencabut aktivasi {$locked->activation_code}: {$reason}",
                ['reason' => $reason],
                $request,
            );

            return $locked->fresh(['order', 'installation.organization', 'package', 'issuer']);
        });
    }

    /**
     * Idempotent balance deduction triggered when online simrs-client finalizes a doctor's SOAP examination.
     *
     * @return array{deducted: bool, already_processed: bool, remaining_balance: int, print_allowed: bool}
     */
    public function deductOnlineEncounter(
        Installation $installation,
        string $encounterRef,
        ?string $note = null,
        ?Request $request = null,
    ): array {
        return DB::transaction(function () use ($installation, $encounterRef, $note, $request): array {
            /** @var Installation $locked */
            $locked = Installation::lockForUpdate()->findOrFail($installation->id);

            if ($locked->connectivity_mode !== 'online') {
                throw ValidationException::withMessages([
                    'installation_uid' => ['Instalasi mode offline tidak menggunakan pemotongan saldo online.'],
                ]);
            }

            $locked->update(['last_seen_at' => now()]);

            if ($locked->license_status !== 'active') {
                throw ValidationException::withMessages([
                    'license_status' => ["Lisensi instalasi berstatus {$locked->license_status}."],
                ]);
            }

            if ($locked->active_plan_type === 'monthly') {
                $expired = $locked->expires_at && $locked->expires_at->isPast();
                if ($expired) {
                    $locked->update(['license_status' => 'expired']);
                }

                return [
                    'deducted' => false,
                    'already_processed' => false,
                    'remaining_balance' => $locked->current_balance,
                    'print_allowed' => ! $expired,
                ];
            }

            $existing = BalanceLedger::where('installation_id', $locked->id)
                ->where('external_encounter_ref', $encounterRef)
                ->first();

            if ($existing) {
                return [
                    'deducted' => false,
                    'already_processed' => true,
                    'remaining_balance' => $locked->current_balance,
                    'print_allowed' => $locked->current_balance > 0,
                ];
            }

            if ($locked->current_balance <= 0) {
                return [
                    'deducted' => false,
                    'already_processed' => false,
                    'remaining_balance' => 0,
                    'print_allowed' => false,
                ];
            }

            $before = $locked->current_balance;
            $after = $before - 1;

            BalanceLedger::create([
                'installation_id' => $locked->id,
                'activation_id' => null,
                'event_type' => 'deduct_encounter',
                'delta' => -1,
                'balance_before' => $before,
                'balance_after' => $after,
                'external_encounter_ref' => $encounterRef,
                'handling_note' => $note ?? 'Pemotongan saldo saat SOAP & rekam medis diperbarui.',
                'actor_id' => null,
                'created_at' => now(),
            ]);

            $locked->update([
                'current_balance' => $after,
                'license_status' => $after === 0 ? 'expired' : 'active',
            ]);

            $this->audit->record(
                null,
                'balance.deduct_encounter',
                'Installation',
                $locked->id,
                "Pemotongan 1 saldo untuk kunjungan {$encounterRef} (sisa: {$after})",
                ['encounter_ref' => $encounterRef, 'balance_after' => $after],
                $request,
            );

            return [
                'deducted' => true,
                'already_processed' => false,
                'remaining_balance' => $after,
                'print_allowed' => $after > 0,
            ];
        });
    }

    /**
     * Parse an optional request code submitted by simrs-client (Base64URL JSON or raw JSON).
     *
     * @return array{nonce: string|null, reported_remaining_balance: int|null}
     */
    private function parseRequestCode(?string $raw, Installation $installation): array
    {
        if (blank($raw)) {
            return ['nonce' => null, 'reported_remaining_balance' => null];
        }

        $trimmed = trim($raw);
        $jsonString = str_starts_with($trimmed, '{')
            ? $trimmed
            : ($this->crypto->base64UrlDecode($trimmed) ?? '');

        $decoded = json_decode($jsonString, true);
        if (! is_array($decoded)) {
            throw ValidationException::withMessages([
                'request_code_raw' => ['Format Request Code tidak valid (harus JSON atau Base64URL JSON dari simrs-client).'],
            ]);
        }

        if (! empty($decoded['installation_uid']) && $decoded['installation_uid'] !== $installation->installation_uid) {
            throw ValidationException::withMessages([
                'request_code_raw' => ['Request Code tidak cocok dengan installation_uid instalasi ini.'],
            ]);
        }

        $reported = isset($decoded['reported_remaining_balance']) && is_numeric($decoded['reported_remaining_balance'])
            ? max(0, (int) $decoded['reported_remaining_balance'])
            : null;

        return [
            'nonce' => isset($decoded['nonce']) ? (string) $decoded['nonce'] : null,
            'reported_remaining_balance' => $reported,
        ];
    }
}
