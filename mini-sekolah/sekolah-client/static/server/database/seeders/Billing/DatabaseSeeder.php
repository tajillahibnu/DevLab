<?php

namespace Database\Seeders\Billing;

use Illuminate\Database\Seeder;
use Modules\Billing\Models\FundingSource;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        FundingSource::updateOrCreate(['code' => 'MANDIRI'], ['name' => 'Pembayaran Mandiri Orang Tua', 'scheme' => 'mandiri', 'discount_percent' => 0]);
        FundingSource::updateOrCreate(['code' => 'BOS'], ['name' => 'Subsidi Dana BOS Reguler', 'scheme' => 'bos', 'discount_percent' => 50]);
        FundingSource::updateOrCreate(['code' => 'PIP'], ['name' => 'Beasiswa Program Indonesia Pintar (PIP)', 'scheme' => 'beasiswa_pip', 'discount_percent' => 100]);
        FundingSource::updateOrCreate(['code' => 'YAYASAN'], ['name' => 'Beasiswa Prestasi Yayasan', 'scheme' => 'yayasan', 'discount_percent' => 75]);
    }
}
