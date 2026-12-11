<?php

namespace Database\Seeders\Template;

use Illuminate\Database\Seeder;
use Modules\Template\Services\RbacSyncService;

class MenuSeeder extends Seeder
{
    /**
     * Seed categories, menus, permissions, and default role mappings
     * dynamically from active module manifests (modules/<Module>/Menu/module.php).
     */
    public function run(): void
    {
        app(RbacSyncService::class)->syncMenusAndPermissions();
    }
}
