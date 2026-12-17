<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Blocks migrate:fresh, migrate:refresh, migrate:reset, migrate:rollback and
 * db:wipe in production and on the protected databases (the development one,
 * DB_PROTECTED_DATABASES). It goes by the database name and not by the
 * environment, so a wrong --env (or a missing .env.testing) can never roll
 * back the development database. The test database stays free: the tests
 * rebuild it on every run.
 */
final class DestructiveCommandGuard
{
    public static function apply(): void
    {
        DB::prohibitDestructiveCommands(self::shouldProhibit());
    }

    public static function shouldProhibit(): bool
    {
        if (app()->isProduction()) {
            return true;
        }

        $connection = config('database.default');
        $database = config("database.connections.{$connection}.database");

        return in_array($database, config('database.protected_databases', []), true);
    }
}
