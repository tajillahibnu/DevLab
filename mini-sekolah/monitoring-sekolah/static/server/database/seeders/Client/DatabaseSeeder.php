<?php

namespace Database\Seeders\Client;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Auth\Support\Rbac;
use Modules\Client\Models\Installation;
use Modules\Client\Models\Organization;
use Modules\Template\Models\Role;
use Modules\Template\Services\RbacSyncService;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $sma = Organization::updateOrCreate(
            ['code' => 'SCH-SMAN1'],
            [
                'npsn' => '20109901',
                'name' => 'SMA Negeri 1 Harapan Bangsa',
                'school_level' => 'sma',
                'email' => 'tatausaha@sman1harapan.sch.id',
                'phone' => '021-77889900',
                'address' => 'Jl. Pendidikan No. 10, Depok',
            ]
        );

        $smp = Organization::updateOrCreate(
            ['code' => 'SCH-SMPN2'],
            [
                'npsn' => '20109902',
                'name' => 'SMP Tunas Cendekia',
                'school_level' => 'smp',
                'email' => 'admin@smptunascendekia.sch.id',
                'phone' => '021-55667788',
                'address' => 'Jl. Merdeka No. 25, Bogor',
            ]
        );

        Installation::updateOrCreate(
            ['installation_uid' => 'SCH-SMAN1-ONLINE-01'],
            [
                'organization_id' => $sma->id,
                'name' => 'Server Utama SMAN 1',
                'connectivity_mode' => 'online',
                'license_status' => 'pending',
                'api_token_hash' => hash('sha256', 'inst_demo_sman1_' . Str::slug($sma->code)),
                'hardware_notes' => 'Server lokal + Anjungan Kiosk TU + Display Jadwal + Printer Thermal',
            ]
        );

        Installation::updateOrCreate(
            ['installation_uid' => 'SCH-SMPN2-OFFLINE-01'],
            [
                'organization_id' => $smp->id,
                'name' => 'Server LAN SMP Tunas Cendekia',
                'connectivity_mode' => 'offline',
                'license_status' => 'pending',
                'api_token_hash' => hash('sha256', 'inst_demo_smp2_' . Str::slug($smp->code)),
                'hardware_notes' => 'Jaringan LAN lokal sekolah (tanpa internet)',
            ]
        );

        $clientRole = Role::where('slug', Rbac::ROLE_CLIENT)->first();
        $clientUser = User::updateOrCreate(
            ['email' => 'client@sman1harapan.sch.id'],
            [
                'name' => 'Operator SMAN 1 Harapan',
                'username' => 'client',
                'password' => Hash::make('password'),
                'role' => Rbac::ROLE_CLIENT,
                'active_role_id' => $clientRole?->id,
                'organization_id' => $sma->id,
                'is_active' => true,
            ]
        );
        app(RbacSyncService::class)->syncUserDefaultRole($clientUser);
    }
}
