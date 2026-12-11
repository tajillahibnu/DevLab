<?php

namespace Database\Seeders\Template;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            MenuSeeder::class,
            UserSeeder::class,
        ]);
    }
}
