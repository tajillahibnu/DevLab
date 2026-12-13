<?php

namespace Database\Seeders\License;

use Illuminate\Database\Seeder;
use Modules\License\Services\LicenseService;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(LicenseService::class)->currentSetting();
    }
}
