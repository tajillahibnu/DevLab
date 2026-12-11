<?php

namespace Database\Seeders\Billing;

use Illuminate\Database\Seeder;
use Modules\Billing\Models\Insurer;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Insurer::firstOrCreate(
            ['code' => 'ASUR-CASHLESS'],
            [
                'name' => 'Asuransi Kesehatan Swasta (Cashless 80%)',
                'insurer_type' => 'private_insurance',
                'default_claim_type' => 'direct_deduct',
                'coverage_mode' => 'percentage',
                'coverage_value' => 80,
            ]
        );

        Insurer::firstOrCreate(
            ['code' => 'CORP-REIMB'],
            [
                'name' => 'Jaminan Perusahaan Mitra (Reimburse)',
                'insurer_type' => 'corporate',
                'default_claim_type' => 'reimburse',
                'coverage_mode' => 'full',
                'coverage_value' => 100,
            ]
        );
    }
}
