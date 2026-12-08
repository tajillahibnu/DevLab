<?php

namespace Modules\License\Services;

use Modules\License\Models\SigningKey;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class CryptoSigningService
{
    public function ensureActiveKey(?User $actor = null): SigningKey
    {
        $existing = SigningKey::where('is_active', true)->latest('id')->first();
        if ($existing) {
            return $existing;
        }

        return $this->rotateKey($actor);
    }

    public function rotateKey(?User $actor = null): SigningKey
    {
        [$publicPem, $privatePem] = $this->generateEs256KeyPair();

        return DB::transaction(function () use ($publicPem, $privatePem, $actor): SigningKey {
            SigningKey::where('is_active', true)->update(['is_active' => false]);

            return SigningKey::create([
                'kid' => 'es256-' . now()->format('YmdHis') . '-' . Str::lower(Str::random(4)),
                'algorithm' => 'ES256',
                'public_key_pem' => $publicPem,
                'private_key_encrypted' => Crypt::encryptString($privatePem),
                'is_active' => true,
                'created_by' => $actor?->id,
            ]);
        });
    }

    /**
     * Sign an associative payload into compact "<base64url_header>.<base64url_payload>.<base64url_sig>".
     *
     * @param  array<string, mixed>  $claims
     */
    public function signPayload(array $claims, SigningKey $signingKey): string
    {
        $header = ['alg' => 'ES256', 'typ' => 'SIMRS-LIC', 'kid' => $signingKey->kid];
        $encodedHeader = $this->base64UrlEncode(json_encode($header, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $encodedPayload = $this->base64UrlEncode(json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $signingInput = $encodedHeader . '.' . $encodedPayload;

        $privatePem = Crypt::decryptString($signingKey->private_key_encrypted);
        $signature = '';
        if (! openssl_sign($signingInput, $signature, $privatePem, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Gagal menandatangani payload aktivasi.');
        }

        return $signingInput . '.' . $this->base64UrlEncode($signature);
    }

    /**
     * Verify signed token using a PEM public key. Returns decoded claims or null if invalid.
     *
     * @return array<string, mixed>|null
     */
    public function verifyPayload(string $token, string $publicKeyPem): ?array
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

        $json = $this->base64UrlDecode($encodedPayload);
        if ($json === null) {
            return null;
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : null;
    }

    public function base64UrlEncode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    public function base64UrlDecode(string $encoded): ?string
    {
        $padded = strtr($encoded, '-_', '+/');
        $mod = strlen($padded) % 4;
        if ($mod > 0) {
            $padded .= str_repeat('=', 4 - $mod);
        }

        $decoded = base64_decode($padded, true);

        return $decoded === false ? null : $decoded;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function generateEs256KeyPair(): array
    {
        $tmpConfig = tempnam(sys_get_temp_dir(), 'simrs_ocnf_');
        if ($tmpConfig === false) {
            throw new RuntimeException('Tidak dapat membuat konfigurasi sementara OpenSSL.');
        }

        try {
            file_put_contents($tmpConfig, "[req]\ndistinguished_name=dn\n[dn]\n");
            $resource = openssl_pkey_new([
                'config' => $tmpConfig,
                'private_key_type' => OPENSSL_KEYTYPE_EC,
                'curve_name' => 'prime256v1',
            ]);

            if (! $resource) {
                throw new RuntimeException('Gagal membuat pasangan kunci ECDSA P-256: ' . openssl_error_string());
            }

            if (! openssl_pkey_export($resource, $privatePem, null, ['config' => $tmpConfig])) {
                throw new RuntimeException('Gagal mengekspor private key ECDSA P-256.');
            }

            $details = openssl_pkey_get_details($resource);
            if (! is_array($details) || empty($details['key'])) {
                throw new RuntimeException('Gagal membaca public key ECDSA P-256.');
            }

            return [$details['key'], $privatePem];
        } finally {
            @unlink($tmpConfig);
        }
    }
}
