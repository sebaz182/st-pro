<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database with the data the system needs to run.
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            DefaultRolesSeeder::class,
            AdminUserSeeder::class,
            DeviceCatalogSeeder::class,
        ]);
    }
}
