<?php

namespace Tests\Feature;

use Modules\License\Models\Activation;

use Modules\Billing\Models\BalanceLedger;
use Modules\Client\Models\Installation;
use Modules\Billing\Models\Order;
use Modules\Client\Models\Organization;
use Modules\Billing\Models\Package;
use Modules\License\Models\SigningKey;
use App\Models\User;
use Modules\License\Services\CryptoSigningService;
use Modules\Auth\Support\Rbac;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonitoringManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_rbac_blocks_unauthorized_roles_and_isolates_client_tenant(): void
    {
        $orgA = Organization::create(['code' => 'ORG-A', 'name' => 'RS A', 'facility_type' => 'rs']);
        $orgB = Organization::create(['code' => 'ORG-B', 'name' => 'Klinik B', 'facility_type' => 'klinik']);

        $instA = Installation::create([
            'organization_id' => $orgA->id,
            'name' => 'Server A',
            'installation_uid' => 'INST-A',
            'connectivity_mode' => 'offline',
        ]);
        Installation::create([
            'organization_id' => $orgB->id,
            'name' => 'Server B',
            'installation_uid' => 'INST-B',
            'connectivity_mode' => 'online',
        ]);

        $marketing = User::factory()->create(['role' => Rbac::ROLE_MARKETING]);
        $hardware = User::factory()->create(['role' => Rbac::ROLE_HARDWARE]);
        $clientA = User::factory()->create(['role' => Rbac::ROLE_CLIENT, 'organization_id' => $orgA->id]);
        $admin = User::factory()->create(['role' => Rbac::ROLE_ADMIN]);

        $pkgMonthly = Package::create([
            'code' => 'M-30',
            'name' => 'Bulanan 30 Hari',
            'billing_mode' => 'monthly',
            'duration_days' => 30,
            'price_idr' => 1000000,
        ]);

        // Marketing can create order, cannot verify order
        $this->actingAs($marketing);
        $orderRes = $this->postJson('/api/orders', [
            'installation_id' => $instA->id,
            'package_id' => $pkgMonthly->id,
        ])->assertCreated();

        $orderId = $orderRes->json('order.id');
        $this->postJson("/api/orders/{$orderId}/verify", ['payment_status' => 'verified'])
            ->assertForbidden();

        // Hardware can update hardware_notes, cannot create users or issue activation
        $this->actingAs($hardware);
        $this->patchJson("/api/installations/{$instA->id}", ['hardware_notes' => 'UPS + Thermal Ready'])
            ->assertOk()
            ->assertJsonPath('installation.hardware_notes', 'UPS + Thermal Ready');
        $this->postJson('/api/activations/issue', ['order_id' => $orderId, 'channel' => 'offline_secret'])
            ->assertForbidden();

        // Admin cannot create superadmin
        $this->actingAs($admin);
        $this->postJson('/api/users', [
            'name' => 'Sneaky Dev',
            'email' => 'sneaky@example.com',
            'password' => 'password123',
            'role' => Rbac::ROLE_SUPERADMIN,
        ])->assertStatus(422)->assertJsonValidationErrors('role');

        // Client A only sees Org A and Inst A
        $this->actingAs($clientA);
        $this->getJson('/api/organizations')
            ->assertOk()
            ->assertJsonCount(1, 'organizations')
            ->assertJsonPath('organizations.0.code', 'ORG-A');
        $this->getJson('/api/installations')
            ->assertOk()
            ->assertJsonCount(1, 'installations')
            ->assertJsonPath('installations.0.installation_uid', 'INST-A');
    }

    public function test_offline_installation_rejects_balance_package_and_issues_verifiable_es256_secret(): void
    {
        $finance = User::factory()->create(['role' => Rbac::ROLE_FINANCE]);
        $software = User::factory()->create(['role' => Rbac::ROLE_SOFTWARE]);

        $org = Organization::create(['code' => 'KLINIK-01', 'name' => 'Klinik Nusantara', 'facility_type' => 'klinik']);
        $offlineInst = Installation::create([
            'organization_id' => $org->id,
            'name' => 'Server LAN Klinik',
            'installation_uid' => 'INST-LAN-01',
            'connectivity_mode' => 'offline',
        ]);

        $pkgBalance = Package::create([
            'code' => 'SALDO-100',
            'name' => 'Saldo 100',
            'billing_mode' => 'balance',
            'quota_amount' => 100,
            'price_idr' => 500000,
        ]);
        $pkgMonthly = Package::create([
            'code' => 'BULAN-30',
            'name' => 'Kontrak 30 Hari',
            'billing_mode' => 'monthly',
            'duration_days' => 30,
            'price_idr' => 1200000,
        ]);

        $admin = User::factory()->create(['role' => Rbac::ROLE_ADMIN]);
        $this->actingAs($admin);
        // Offline cannot order balance package
        $this->postJson('/api/orders', [
            'installation_id' => $offlineInst->id,
            'package_id' => $pkgBalance->id,
        ])->assertStatus(422)->assertJsonValidationErrors('package_id');

        $orderId = $this->postJson('/api/orders', [
            'installation_id' => $offlineInst->id,
            'package_id' => $pkgMonthly->id,
        ])->assertCreated()->json('order.id');

        $this->actingAs($finance);
        $this->postJson("/api/orders/{$orderId}/verify", [
            'payment_status' => 'verified',
            'payment_reference' => 'TRF-001',
        ])->assertOk();

        $this->actingAs($software);
        // Offline cannot use online_link channel
        $this->postJson('/api/activations/issue', [
            'order_id' => $orderId,
            'channel' => 'online_link',
        ])->assertStatus(422)->assertJsonValidationErrors('channel');

        $requestCode = app(CryptoSigningService::class)->base64UrlEncode(json_encode([
            'installation_uid' => 'INST-LAN-01',
            'nonce' => 'req-nonce-123',
        ]));

        $issueRes = $this->postJson('/api/activations/issue', [
            'order_id' => $orderId,
            'channel' => 'offline_secret',
            'request_code_raw' => $requestCode,
        ])->assertCreated();

        $signedPayload = $issueRes->json('activation.signed_payload');
        $key = SigningKey::where('is_active', true)->firstOrFail();

        $claims = app(CryptoSigningService::class)->verifyPayload($signedPayload, $key->public_key_pem);
        $this->assertNotNull($claims);
        $this->assertSame('INST-LAN-01', $claims['sub']);
        $this->assertSame('monthly', $claims['plan']);
        $this->assertSame('req-nonce-123', $claims['nonce']);
        $this->assertSame(1, $claims['seq']);
    }

    public function test_online_claim_idempotent_soap_deduction_and_balance_reset_with_note(): void
    {
        $admin = User::factory()->create(['role' => Rbac::ROLE_ADMIN]);
        $finance = User::factory()->create(['role' => Rbac::ROLE_FINANCE]);

        $org = Organization::create(['code' => 'RS-ON-01', 'name' => 'RS Online Jaya', 'facility_type' => 'rs']);
        $plainToken = 'inst_secret_test_token_123';
        $onlineInst = Installation::create([
            'organization_id' => $org->id,
            'name' => 'Server Utama',
            'installation_uid' => 'INST-ON-01',
            'connectivity_mode' => 'online',
            'api_token_hash' => hash('sha256', $plainToken),
        ]);

        $pkgBalance = Package::create([
            'code' => 'SALDO-10',
            'name' => 'Saldo 10 Pasien',
            'billing_mode' => 'balance',
            'quota_amount' => 10,
            'price_idr' => 200000,
        ]);

        $this->actingAs($admin);
        $order1 = Order::create([
            'order_number' => 'ORD-TEST-01',
            'organization_id' => $org->id,
            'installation_id' => $onlineInst->id,
            'package_id' => $pkgBalance->id,
            'amount_idr' => 200000,
            'payment_status' => 'verified',
            'verified_by' => $finance->id,
            'verified_at' => now(),
            'created_by' => $admin->id,
        ]);

        $issue1 = $this->postJson('/api/activations/issue', [
            'order_id' => $order1->id,
            'channel' => 'online_link',
        ])->assertCreated();

        $claimToken = $issue1->json('claim_token');
        $this->assertNotEmpty($claimToken);

        // Online simrs-client claims the link once
        $this->postJson('/api/client/claim', [
            'claim_token' => $claimToken,
            'installation_uid' => 'INST-ON-01',
        ])->assertOk()->assertJsonPath('status', 'claimed');

        // Re-claiming fails
        $this->postJson('/api/client/claim', [
            'claim_token' => $claimToken,
            'installation_uid' => 'INST-ON-01',
        ])->assertStatus(422);

        // First SOAP completion deducts 1
        $this->withToken($plainToken)
            ->postJson('/api/client/deduct-encounter', [
                'installation_uid' => 'INST-ON-01',
                'encounter_ref' => 'ENC-2026-0001',
            ])
            ->assertOk()
            ->assertJson([
                'deducted' => true,
                'already_processed' => false,
                'remaining_balance' => 9,
                'print_allowed' => true,
            ]);

        // Editing/updating SOAP on the same encounter is idempotent (no double charge)
        $this->withToken($plainToken)
            ->postJson('/api/client/deduct-encounter', [
                'installation_uid' => 'INST-ON-01',
                'encounter_ref' => 'ENC-2026-0001',
            ])
            ->assertOk()
            ->assertJson([
                'deducted' => false,
                'already_processed' => true,
                'remaining_balance' => 9,
                'print_allowed' => true,
            ]);

        // Renewing package while 9 balance remains requires handling note
        $order2 = Order::create([
            'order_number' => 'ORD-TEST-02',
            'organization_id' => $org->id,
            'installation_id' => $onlineInst->id,
            'package_id' => $pkgBalance->id,
            'amount_idr' => 200000,
            'payment_status' => 'verified',
            'verified_by' => $finance->id,
            'verified_at' => now(),
            'created_by' => $admin->id,
        ]);

        $this->actingAs($finance);
        $this->postJson('/api/activations/issue', [
            'order_id' => $order2->id,
            'channel' => 'online_link',
        ])->assertStatus(422)->assertJsonValidationErrors('remaining_balance_handling_note');

        $this->postJson('/api/activations/issue', [
            'order_id' => $order2->id,
            'channel' => 'online_link',
            'remaining_balance_handling_note' => 'Sisa 9 saldo dikompensasi manual via invoice bulan berikutnya.',
        ])->assertCreated();

        $this->assertSame(10, $onlineInst->fresh()->current_balance);
        $resetLedger = BalanceLedger::where('installation_id', $onlineInst->id)
            ->where('event_type', 'reset_forfeited')
            ->first();

        $this->assertNotNull($resetLedger);
        $this->assertSame(9, $resetLedger->balance_before);
        $this->assertSame(0, $resetLedger->balance_after);
        $this->assertStringContainsString('dikompensasi manual', $resetLedger->handling_note);
    }
}
