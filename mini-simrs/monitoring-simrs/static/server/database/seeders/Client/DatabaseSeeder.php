<?php

namespace Database\Seeders\Client;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\Support\Rbac;
use Modules\Client\Models\Installation;
use Modules\Client\Models\Organization;
use Modules\Template\Services\RbacSyncService;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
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

        app(RbacSyncService::class)->syncUserDefaultRole($clientUser);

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
    }
}
