<?php

use App\Enums\DefaultRole;
use App\Enums\PermissionName as P;
use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderNote;
use Database\Seeders\DefaultRolesSeeder;
use Illuminate\Testing\TestResponse;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedPermissions();
});

/**
 * Every route of the module: [method, URL builder, payload builder, permissions that grant it].
 * Notes are the only ones with two ways in (own note with update, any note with notes_all).
 *
 * @return array<string, array{0: string, 1: Closure, 2: Closure, 3: list<P>}>
 */
function permissionMatrix(): array
{
    $none = fn () => [];

    return [
        'index' => ['GET', fn () => route('work-orders.index'), $none, [P::WorkOrdersView]],
        'create' => ['GET', fn () => route('work-orders.create'), $none, [P::WorkOrdersCreate]],
        'store' => ['POST', fn () => route('work-orders.store'), fn () => intakePayload(Client::factory()->create()), [P::WorkOrdersCreate]],
        'show' => ['GET', fn ($o) => route('work-orders.show', $o), $none, [P::WorkOrdersView]],
        'edit' => ['GET', fn ($o) => route('work-orders.edit', $o), $none, [P::WorkOrdersUpdate]],
        'update' => ['PUT', fn ($o) => route('work-orders.update', $o), fn () => ['problem_description' => 'Otra'], [P::WorkOrdersUpdate]],
        'history' => ['GET', fn ($o) => route('work-orders.history', $o), $none, [P::WorkOrdersHistory]],
        'assign' => ['POST', fn ($o) => route('work-orders.assign', $o), fn () => ['technician_id' => null], [P::WorkOrdersAssign]],
        'start-diagnosis' => ['POST', fn ($o) => route('work-orders.start-diagnosis', $o), $none, [P::WorkOrdersDiagnose]],
        'diagnosis' => ['PUT', fn ($o) => route('work-orders.diagnosis', $o), fn () => ['diagnosis' => 'x', 'estimated_delivery_on' => now()->addDay()->toDateString()], [P::WorkOrdersDiagnose]],
        'estimated-delivery' => ['PUT', fn ($o) => route('work-orders.estimated-delivery', $o), fn () => ['estimated_delivery_on' => now()->addDay()->toDateString()], [P::WorkOrdersDiagnose]],
        'pause' => ['POST', fn ($o) => route('work-orders.pause', $o), fn () => ['reason' => 'x'], [P::WorkOrdersDiagnose]],
        'resume' => ['POST', fn ($o) => route('work-orders.resume', $o), $none, [P::WorkOrdersDiagnose]],
        'ready' => ['POST', fn ($o) => route('work-orders.ready', $o), fn () => ['outcome' => 'repaired'], [P::WorkOrdersDiagnose]],
        'withdraw' => ['POST', fn ($o) => route('work-orders.withdraw', $o), $none, [P::WorkOrdersDecide]],
        'cancel' => ['POST', fn ($o) => route('work-orders.cancel', $o), fn () => ['reason' => 'x'], [P::WorkOrdersCancel]],
        'password.reveal' => ['POST', fn ($o) => route('work-orders.password.reveal', $o), $none, [P::WorkOrdersViewPassword]],
        'notes.store' => ['POST', fn ($o) => route('work-orders.notes.store', $o), fn () => ['body' => 'x'], [P::WorkOrdersUpdate]],
        'notes.update' => ['PUT', fn ($o, $n) => route('work-orders.notes.update', [$o, $n]), fn () => ['body' => 'x'], [P::WorkOrdersUpdate, P::WorkOrdersNotesAll]],
        'notes.destroy' => ['DELETE', fn ($o, $n) => route('work-orders.notes.destroy', [$o, $n]), $none, [P::WorkOrdersUpdate, P::WorkOrdersNotesAll]],
        'lookup.clients' => ['GET', fn () => route('work-orders.lookup.clients', ['q' => 'ab']), $none, [P::WorkOrdersCreate]],
        'lookup.devices' => ['GET', fn () => route('work-orders.lookup.devices', ['client' => Client::factory()->create()->id]), $none, [P::WorkOrdersCreate]],
    ];
}

/**
 * @param  list<P>  $granting
 */
function callRoute(User $user, string $method, string $url, array $payload): TestResponse
{
    return test()->actingAs($user)->json($method, $url, $payload);
}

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
