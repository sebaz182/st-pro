<?php

use Database\Seeders\DeviceCatalogSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Devices module (docs/proyecto.md section 6): loads the initial catalog in
 * installations that already exist. A migration runs once per installation, so
 * what the business later deletes or edits is not brought back. The seeder is
 * also idempotent and fresh installs get it from DatabaseSeeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new DeviceCatalogSeeder)->run();
    }

    public function down(): void
    {
        // Data migration: the catalog is not removed.
    }
};
