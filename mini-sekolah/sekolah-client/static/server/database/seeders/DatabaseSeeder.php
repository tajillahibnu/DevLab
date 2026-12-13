<?php

namespace Database\Seeders;

use Database\Seeders\Academic\DatabaseSeeder as AcademicDatabaseSeeder;
use Database\Seeders\Billing\DatabaseSeeder as BillingDatabaseSeeder;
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

        $modules = [
            'installation_settings' => LicenseDatabaseSeeder::class,
            'units' => HrisDatabaseSeeder::class,
            'queue_channels' => QueueDatabaseSeeder::class,
            'items' => InventoryDatabaseSeeder::class,
            'funding_sources' => BillingDatabaseSeeder::class,
            'students' => AcademicDatabaseSeeder::class,
        ];

        foreach ($modules as $table => $seeder) {
            if (Schema::hasTable($table)) {
                $this->call($seeder);
            }
        }
    }
}
