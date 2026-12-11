<?php

namespace Database\Seeders\License;

use Illuminate\Database\Seeder;
use Modules\License\Models\InstallationSetting;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $setting = InstallationSetting::firstOrCreate(
            ['id' => 1],
            [
                'facility_name' => 'RS Harapan Sehat',
                'facility_address' => 'Jl. Kesehatan No. 12, Jakarta',
                'facility_phone' => '021-5550123',
                'facility_timezone' => 'WIB',
                'receipt_footer' => 'Semoga lekas sembuh · Simpan bukti ini sebagai arsip resmi',
                'require_initial_assessment_before_soap' => false,
                'installation_uid' => 'INST-RS-DEMO-LAN',
                'connectivity_mode' => 'offline',
                'monitoring_base_url' => 'http://127.0.0.1:8001',
                'license_status' => 'unactivated',
                'last_monotonic_ts' => now()->timestamp,
            ]
        );

        if (blank($setting->facility_address)) {
            $setting->update([
                'facility_address' => 'Jl. Kesehatan No. 12, Jakarta',
                'facility_phone' => '021-5550123',
                'facility_timezone' => 'WIB',
                'receipt_footer' => 'Semoga lekas sembuh · Simpan bukti ini sebagai arsip resmi',
            ]);
        }
    }
}
