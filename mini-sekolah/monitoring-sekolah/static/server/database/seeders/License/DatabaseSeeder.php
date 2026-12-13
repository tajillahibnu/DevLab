<?php

namespace Database\Seeders\License;

use Illuminate\Database\Seeder;
use Modules\License\Services\CryptoSigningService;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(CryptoSigningService::class)->ensureActiveKey();
    }
}
