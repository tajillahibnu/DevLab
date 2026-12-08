<?php

namespace Database\Seeders;

use Modules\Client\Models\Installation;
use Modules\Client\Models\Organization;
use Modules\Billing\Models\Package;
use App\Models\User;
use Modules\License\Services\CryptoSigningService;
use Modules\Auth\Support\Rbac;
use Modules\Management\Models\Role;
use Modules\Management\Services\RbacSyncService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $superadmin = User::updateOrCreate(
            ['email' => 'superadmin@id-grow.id'],
            [
                'name' => 'Superadmin Dev',
                'username' => 'superadmin',
                'password' => Hash::make('password'),
                'role' => Rbac::ROLE_SUPERADMIN,
                'organization_id' => null,
                'is_active' => true,
            ]
        );

        $finance = User::updateOrCreate(
            ['email' => 'finance@id-grow.id'],
            [
                'name' => 'Finance Verifier',
                'username' => 'finance',
                'password' => Hash::make('password'),
                'role' => Rbac::ROLE_FINANCE,
                'organization_id' => null,
                'is_active' => true,
            ]
        );

        $org = Organization::firstOrCreate(
            ['code' => 'RS-DEMO-01'],
            [
                'name' => 'RS Harapan Sehat',
                'facility_type' => 'rs',
                'email' => 'it@rsharapansehat.id',
                'phone' => '021-5550123',
                'address' => 'Jl. Kesehatan No. 12',
                'is_active' => true,
            ]
        );

        $clientUser = User::updateOrCreate(
            ['email' => 'client@rsharapansehat.id'],
            [
                'name' => 'IT RS Harapan Sehat',
                'username' => 'client',
                'password' => Hash::make('password'),
                'role' => Rbac::ROLE_CLIENT,
                'organization_id' => $org->id,
                'is_active' => true,
            ]
        );

        $rbac = app(RbacSyncService::class);
        $rbac->ensureDefaultsSeeded();
        foreach ([$superadmin, $finance, $clientUser] as $u) {
            $rbac->syncUserDefaultRole($u);
        }

        $roleIdsBySlug = Role::pluck('id', 'slug');
        if (isset($roleIdsBySlug['admin'], $roleIdsBySlug['finance'])) {
            $superadmin->roles()->syncWithoutDetaching([
                $roleIdsBySlug['admin'] => ['is_primary' => false],
                $roleIdsBySlug['finance'] => ['is_primary' => false],
            ]);
        }

        Installation::firstOrCreate(
            ['installation_uid' => 'INST-RS-DEMO-LAN'],
            [
                'organization_id' => $org->id,
                'name' => 'Server Lokal Gedung A',
                'connectivity_mode' => 'offline',
                'license_status' => 'pending',
                'hardware_notes' => 'LAN lokal rumah sakit, thermal kiosk + 2 printer etiket',
            ]
        );

        Installation::firstOrCreate(
            ['installation_uid' => 'INST-RS-DEMO-NET'],
            [
                'organization_id' => $org->id,
                'name' => 'Server Poli Terpadu (Online)',
                'connectivity_mode' => 'online',
                'license_status' => 'pending',
                'api_token_hash' => hash('sha256', 'inst_demo_online_token_dev_only'),
            ]
        );

        Package::firstOrCreate(
            ['code' => 'MONTHLY-30D'],
            [
                'name' => 'Kontrak Bulanan 30 Hari (Unlimited)',
                'billing_mode' => 'monthly',
                'quota_amount' => null,
                'duration_days' => 30,
                'price_idr' => 2500000,
                'is_active' => true,
                'description' => 'Cocok untuk instalasi offline LAN maupun online tanpa batas pasien.',
            ]
        );

        Package::firstOrCreate(
            ['code' => 'SALDO-500'],
            [
                'name' => 'Paket Saldo 500 Kunjungan',
                'billing_mode' => 'balance',
                'quota_amount' => 500,
                'duration_days' => null,
                'price_idr' => 1500000,
                'is_active' => true,
                'description' => 'Khusus mode online. Terpotong 1 saldo per kunjungan saat SOAP selesai diisi.',
            ]
        );

        app(CryptoSigningService::class)->ensureActiveKey($superadmin);
    }
}
