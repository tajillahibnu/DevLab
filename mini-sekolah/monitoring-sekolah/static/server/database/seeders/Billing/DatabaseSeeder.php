<?php

namespace Database\Seeders\Billing;

use Illuminate\Database\Seeder;
use Modules\Billing\Models\Package;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $packages = [
            [
                'code' => 'RPT-100',
                'name' => 'Paket Saldo 100 Rapor/Dokumen',
                'billing_mode' => 'balance',
                'quota_amount' => 100,
                'duration_days' => null,
                'price_idr' => 350000,
                'description' => 'Khusus mode online. Terpotong 1 saldo per finalisasi rapor atau dokumen resmi siswa.',
            ],
            [
                'code' => 'RPT-500',
                'name' => 'Paket Saldo 500 Rapor/Dokumen',
                'billing_mode' => 'balance',
                'quota_amount' => 500,
                'duration_days' => null,
                'price_idr' => 1450000,
                'description' => 'Khusus mode online. Hemat untuk sekolah menengah dengan rombel besar.',
            ],
            [
                'code' => 'SCH-30D',
                'name' => 'Kontrak Sekolah 30 Hari',
                'billing_mode' => 'monthly',
                'quota_amount' => null,
                'duration_days' => 30,
                'price_idr' => 1250000,
                'description' => 'Tersedia untuk mode online maupun offline LAN. Kuota siswa & cetak tidak terbatas.',
            ],
            [
                'code' => 'SCH-180D',
                'name' => 'Kontrak 1 Semester (180 Hari)',
                'billing_mode' => 'monthly',
                'quota_amount' => null,
                'duration_days' => 180,
                'price_idr' => 6500000,
                'description' => 'Kontrak aktif penuh selama 1 semester ajaran.',
            ],
        ];

        foreach ($packages as $pkg) {
            Package::updateOrCreate(['code' => $pkg['code']], $pkg);
        }
    }
}
