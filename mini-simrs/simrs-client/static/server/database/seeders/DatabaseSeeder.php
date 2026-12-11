<?php

namespace Database\Seeders;

use Database\Seeders\Billing\DatabaseSeeder as BillingDatabaseSeeder;
use Database\Seeders\His\DatabaseSeeder as HisDatabaseSeeder;
use Database\Seeders\Hris\DatabaseSeeder as HrisDatabaseSeeder;
use Database\Seeders\Inventory\DatabaseSeeder as InventoryDatabaseSeeder;
use Database\Seeders\License\DatabaseSeeder as LicenseDatabaseSeeder;
use Database\Seeders\Queue\DatabaseSeeder as QueueDatabaseSeeder;
use Database\Seeders\Template\DatabaseSeeder as TemplateDatabaseSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(TemplateDatabaseSeeder::class);

        $this->callMigratedModuleSeeders();
    }

    /**
     * Seed modules only if their tables have been migrated.
     */
    protected function callMigratedModuleSeeders(): void
    {
        $modules = [
            'installation_settings' => LicenseDatabaseSeeder::class,
            'units' => HrisDatabaseSeeder::class,
            'queue_channels' => QueueDatabaseSeeder::class,
            'items' => InventoryDatabaseSeeder::class,
            'patients' => HisDatabaseSeeder::class,
            'insurers' => BillingDatabaseSeeder::class,
        ];

        foreach ($modules as $table => $seeder) {
            if (Schema::hasTable($table)) {
                $this->call($seeder);
            }
        }
    }
}
