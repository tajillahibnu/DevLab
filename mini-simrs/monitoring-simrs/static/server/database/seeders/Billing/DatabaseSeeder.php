<?php

namespace Database\Seeders\Billing;

use Illuminate\Database\Seeder;
use Modules\Billing\Models\Package;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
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
    }
}
