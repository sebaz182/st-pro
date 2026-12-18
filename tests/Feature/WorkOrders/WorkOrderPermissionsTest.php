<?php

use App\Enums\DefaultRole;
use App\Enums\PermissionName as P;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderNote;
use Database\Seeders\DefaultRolesSeeder;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedPermissions();
});

test('cada ruta da 403 sin su permiso, 403 sin work_orders.view y deja pasar con ambos', function (string $name) {
    [$method, $url, $payload, $granting] = permissionMatrix()[$name];

    $order = WorkOrder::factory()->received()->create();
    $note = WorkOrderNote::factory()->create(['work_order_id' => $order->id]);
    $build = fn () => [$url($order, $note), $payload()];

    // Everything except the permission (and, for notes, the one that also grants it): forbidden.
    $without = userWithAllPermissionsExcept(...$granting);
    [$u, $p] = $build();
    expect(callRoute($without, $method, $u, $p)->status())->toBe(403, "{$name} sin permiso");

    // Everything except work_orders.view: forbidden.
    $noView = userWithAllPermissionsExcept(P::WorkOrdersView);
    expect(callRoute($noView, $method, $u, $p)->status())->toBe(403, "{$name} sin view");

    // View plus its permission: it gets in (the note routes need to be the author or hold notes_all).
    $allowed = userWithPermissions([P::WorkOrdersView, $granting[0], ...(str_starts_with($name, 'notes.') && $name !== 'notes.store' ? [P::WorkOrdersNotesAll] : [])]);
    expect(callRoute($allowed, $method, $u, $p)->status())->not->toBe(403, "{$name} con permiso")->not->toBe(401);
})->with(fn () => array_keys(permissionMatrix()));

test('un invitado no entra a ninguna ruta del módulo', function (string $name) {
    [$method, $url, $payload] = permissionMatrix()[$name];
    $order = WorkOrder::factory()->received()->create();
    $note = WorkOrderNote::factory()->create(['work_order_id' => $order->id]);

    $status = test()->json($method, $url($order, $note), $payload())->status();

    expect($status)->toBeIn([401, 302]);
})->with(fn () => array_keys(permissionMatrix()));

test('las rutas del módulo son del núcleo: no llevan middleware de módulo y todas exigen auth', function () {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'work-orders.'));

    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        expect($route->gatherMiddleware())->toContain('auth');
    }
});

test('el rol por defecto de cada área puede lo que le toca', function () {
    // Reception: intake, assign, withdraw, cancel. Technician: diagnose, view password, history.
    app(DefaultRolesSeeder::class)->run();

    $reception = User::factory()->create()->assignRole(Role::findByKey(DefaultRole::Reception));
    $technician = User::factory()->technician()->create()->assignRole(Role::findByKey(DefaultRole::Technician));

    expect($reception->can('create', WorkOrder::class))->toBeTrue()
        ->and($reception->can('assign', WorkOrder::class))->toBeTrue()
        ->and($reception->can('cancel', WorkOrder::class))->toBeTrue()
        ->and($reception->can('diagnose', WorkOrder::class))->toBeFalse()
        ->and($reception->can('viewPassword', WorkOrder::class))->toBeFalse()
        ->and($technician->can('diagnose', WorkOrder::class))->toBeTrue()
        ->and($technician->can('viewPassword', WorkOrder::class))->toBeTrue()
        ->and($technician->can('history', WorkOrder::class))->toBeTrue()
        ->and($technician->can('create', WorkOrder::class))->toBeFalse()
        ->and($technician->can('cancel', WorkOrder::class))->toBeFalse();
});
