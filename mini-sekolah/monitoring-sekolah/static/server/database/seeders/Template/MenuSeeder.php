<?php

namespace Database\Seeders\Template;

use Illuminate\Database\Seeder;
use Modules\Template\Services\RbacSyncService;

class MenuSeeder extends Seeder
{
    public function run(): void
    {
        app(RbacSyncService::class)->syncMenusAndPermissions();
    }
}
