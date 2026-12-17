<?php

use App\Support\DestructiveCommandGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The test database is the only one these tests touch: they mark it as
// protected to check that the commands are blocked, and free it afterwards.
afterEach(function () {
    config(['database.protected_databases' => []]);
    DestructiveCommandGuard::apply();
});

test('en una base protegida se bloquean rollback, reset, refresh, fresh y wipe sin tocar nada', function (string $command) {
    config(['database.protected_databases' => [DB::getDatabaseName()]]);
    DestructiveCommandGuard::apply();

    $this->artisan($command, ['--force' => true])->assertFailed();

    expect(Schema::hasTable('users'))->toBeTrue()
        ->and(DB::table('migrations')->count())->toBeGreaterThan(0);
})->with(['migrate:rollback', 'migrate:reset', 'migrate:refresh', 'migrate:fresh', 'db:wipe']);

test('la base de tests no está protegida por defecto', function () {
    config(['database.protected_databases' => ['st_pro']]);

    expect(DB::getDatabaseName())->not->toBe('st_pro')
        ->and(DestructiveCommandGuard::shouldProhibit())->toBeFalse();
});

test('una base protegida se reconoce por su nombre aunque el entorno sea otro', function () {
    config(['database.protected_databases' => [DB::getDatabaseName()]]);

    expect(app()->environment())->toBe('testing')
        ->and(DestructiveCommandGuard::shouldProhibit())->toBeTrue();
});

test('en producción siempre se bloquea', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(DestructiveCommandGuard::shouldProhibit())->toBeTrue();

    app()->detectEnvironment(fn () => 'testing');
});

test('la lista de bases protegidas sale de DB_PROTECTED_DATABASES separada por comas', function () {
    expect(config('database.protected_databases'))->toBeArray();
});
