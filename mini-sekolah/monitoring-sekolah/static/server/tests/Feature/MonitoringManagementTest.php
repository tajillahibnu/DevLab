<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Auth\Support\Rbac;
use Modules\Billing\Models\Order;
use Modules\Billing\Models\Package;
use Modules\Client\Models\Installation;
use Modules\Client\Models\Organization;
use Modules\License\Services\CryptoSigningService;
use Tests\TestCase;

class MonitoringManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_rbac_blocks_unauthorized_roles_and_isolates_client_school(): void
    {
        $orgA = Organization::create(['code' => 'SCH-A', 'name' => 'SMA Harapan A', 'school_level' => 'sma']);
        $orgB = Organization::create(['code' => 'SCH-B', 'name' => 'SMP Bina B', 'school_level' => 'smp']);

        $instA = Installation::create([
            'organization_id' => $orgA->id,
            'name' => 'Server A',
            'installation_uid' => 'SCH-INST-A',
            'connectivity_mode' => 'offline',
        ]);
        Installation::create([
            'organization_id' => $orgB->id,
            'name' => 'Server B',
            'installation_uid' => 'SCH-INST-B',
            'connectivity_mode' => 'online',
        ]);

        $marketing = User::factory()->create(['role' => Rbac::ROLE_MARKETING]);
        $hardware = User::factory()->create(['role' => Rbac::ROLE_HARDWARE]);
        $clientA = User::factory()->create(['role' => Rbac::ROLE_CLIENT, 'organization_id' => $orgA->id]);
        $admin = User::factory()->create(['role' => Rbac::ROLE_ADMIN]);

        $pkgMonthly = Package::create([
            'code' => 'SCH-30',
            'name' => 'Bulanan 30 Hari',
            'billing_mode' => 'monthly',
            'duration_days' => 30,
            'price_idr' => 1250000,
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

        // Hardware can update hardware_notes, cannot issue activation
        $this->actingAs($hardware);
        $this->patchJson("/api/installations/{$instA->id}", ['hardware_notes' => 'Kiosk TU + Printer Thermal Siap'])
            ->assertOk()
            ->assertJsonPath('installation.hardware_notes', 'Kiosk TU + Printer Thermal Siap');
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
            ->assertJsonPath('organizations.0.code', 'SCH-A');
        $this->getJson('/api/installations')
            ->assertOk()
            ->assertJsonCount(1, 'installations')
            ->assertJsonPath('installations.0.installation_uid', 'SCH-INST-A');
    }

    public function test_offline_installation_rejects_balance_package_and_issues_verifiable_es256_secret(): void
    {
        $marketing = User::factory()->create(['role' => Rbac::ROLE_MARKETING]);
        $finance = User::factory()->create(['role' => Rbac::ROLE_FINANCE]);
        $software = User::factory()->create(['role' => Rbac::ROLE_SOFTWARE]);

        $org = Organization::create(['code' => 'SMK-01', 'name' => 'SMK Nusantara', 'school_level' => 'smk']);
        $offlineInst = Installation::create([
            'organization_id' => $org->id,
            'name' => 'Server LAN SMK',
            'installation_uid' => 'SCH-LAN-01',
            'connectivity_mode' => 'offline',
        ]);

        $pkgBalance = Package::create([
            'code' => 'RPT-100',
            'name' => 'Saldo 100 Rapor',
            'billing_mode' => 'balance',
            'quota_amount' => 100,
            'price_idr' => 350000,
        ]);
        $pkgMonthly = Package::create([
            'code' => 'SCH-30D',
            'name' => 'Kontrak 30 Hari',
            'billing_mode' => 'monthly',
            'duration_days' => 30,
            'price_idr' => 1250000,
        ]);

        $this->actingAs($marketing);
        $this->postJson('/api/orders', [
            'installation_id' => $offlineInst->id,
            'package_id' => $pkgBalance->id,
        ])->assertStatus(422)->assertJsonValidationErrors('package_id');

        $orderId = $this->postJson('/api/orders', [
            'installation_id' => $offlineInst->id,
            'package_id' => $pkgMonthly->id,
        ])->assertCreated()->json('order.id');

        $this->actingAs($finance);
        $this->postJson("/api/orders/{$orderId}/verify", ['payment_status' => 'verified'])
            ->assertOk();

        $this->actingAs($software);
        $issueRes = $this->postJson('/api/activations/issue', [
            'order_id' => $orderId,
            'channel' => 'offline_secret',
        ])->assertCreated();

        $signedPayload = $issueRes->json('activation.signed_payload');
        $pubPem = $issueRes->json('activation.signing_key.public_key_pem');
        $claims = app(CryptoSigningService::class)->verifyPayload($signedPayload, $pubPem);

        $this->assertIsArray($claims);
        $this->assertSame('SCH-LAN-01', $claims['sub']);
        $this->assertSame('monthly', $claims['plan']);
        $this->assertSame(1, $claims['seq']);
    }

    public function test_online_balance_reset_requires_note_and_deducts_idempotently(): void
    {
        $admin = User::factory()->create(['role' => Rbac::ROLE_ADMIN]);
        $org = Organization::create(['code' => 'SD-01', 'name' => 'SD Cendekia', 'school_level' => 'sd']);
        $instRes = $this->actingAs($admin)->postJson('/api/installations', [
            'organization_id' => $org->id,
            'name' => 'Server Cloud SD',
            'installation_uid' => 'SCH-ONL-01',
            'connectivity_mode' => 'online',
        ])->assertCreated();

        $instId = $instRes->json('installation.id');
        $apiToken = $instRes->json('plain_api_token');

        $pkg = Package::create([
            'code' => 'RPT-10',
            'name' => 'Saldo 10',
            'billing_mode' => 'balance',
            'quota_amount' => 10,
            'price_idr' => 100000,
        ]);

        $order1 = $this->postJson('/api/orders', ['installation_id' => $instId, 'package_id' => $pkg->id])->assertCreated()->json('order.id');
        $this->postJson("/api/orders/{$order1}/verify", ['payment_status' => 'verified'])->assertOk();
        $act1 = $this->postJson('/api/activations/issue', ['order_id' => $order1, 'channel' => 'online_link'])->assertCreated();
        $claimToken = $act1->json('claim_token');

        $this->postJson('/api/client/claim', [
            'claim_token' => $claimToken,
            'installation_uid' => 'SCH-ONL-01',
        ])->assertOk()->assertJsonPath('status', 'claimed');

        // Idempotent deduction
        $this->withToken($apiToken)->postJson('/api/client/deduct-usage', [
            'installation_uid' => 'SCH-ONL-01',
            'usage_ref' => 'RPT-2026-001',
        ])->assertOk()->assertJsonPath('deducted', true)->assertJsonPath('remaining_balance', 9);

        $this->withToken($apiToken)->postJson('/api/client/deduct-usage', [
            'installation_uid' => 'SCH-ONL-01',
            'usage_ref' => 'RPT-2026-001',
        ])->assertOk()->assertJsonPath('deducted', false)->assertJsonPath('already_processed', true)->assertJsonPath('remaining_balance', 9);

        // Renew with remaining balance requires handling note
        $order2 = $this->postJson('/api/orders', ['installation_id' => $instId, 'package_id' => $pkg->id])->assertCreated()->json('order.id');
        $this->postJson("/api/orders/{$order2}/verify", ['payment_status' => 'verified'])->assertOk();

        $this->postJson('/api/activations/issue', [
            'order_id' => $order2,
            'channel' => 'online_link',
        ])->assertStatus(422)->assertJsonValidationErrors('remaining_balance_handling_note');

        $this->postJson('/api/activations/issue', [
            'order_id' => $order2,
            'channel' => 'online_link',
            'remaining_balance_handling_note' => 'Sisa 9 saldo diselesaikan secara manual saat perpanjangan.',
        ])->assertCreated();
    }
}
