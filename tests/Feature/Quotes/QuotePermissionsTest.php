<?php

use App\Actions\Quotes\CreateQuote;
use App\Enums\PermissionName as P;
use App\Models\Quote;
use App\Models\User;
use App\Models\WorkOrder;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedPermissions();
});

/**
 * @return array{0: WorkOrder, 1: Quote}
 */
function orderWithDraft(): array
{
    $order = diagnosedOrder();
    $draft = app(CreateQuote::class)->handle(User::factory()->admin()->create(), $order);

    return [$order, $draft];
}

test('cada ruta de presupuestos: 403 sin su permiso, 403 sin ver la OT y no es 403 con ambos', function (string $name) {
    [$method, $url, $payload, $permissions] = quoteRoutes()[$name];

    foreach ($permissions as $permission) {
        [$order, $quote] = orderWithDraft();

        $this->actingAs(userWithAllPermissionsExcept($permission))->json($method, $url($order, $quote), $payload())->assertForbidden();
    }

    [$order, $quote] = orderWithDraft();
    $this->actingAs(userWithAllPermissionsExcept(P::WorkOrdersView))->json($method, $url($order, $quote), $payload())->assertForbidden();

    [$order, $quote] = orderWithDraft();
    expect($this->actingAs(userWithPermissions([P::WorkOrdersView, ...$permissions]))->json($method, $url($order, $quote), $payload())->status())->not->toBe(403);
})->with(array_keys(quoteRoutes()));

test('un invitado no entra a las rutas de presupuestos', function (string $name) {
    [$method, $url, $payload] = quoteRoutes()[$name];
    [$order, $quote] = orderWithDraft();

    expect($this->json($method, $url($order, $quote), $payload())->status())->toBeIn([401, 302]);
})->with(array_keys(quoteRoutes()));

test('el presupuesto de otra OT da 404', function (string $name) {
    [$method, $url, $payload] = quoteRoutes()[$name];
    [, $quote] = orderWithDraft();
    $other = diagnosedOrder();

    $this->actingAs(User::factory()->admin()->create())->json($method, $url($other, $quote), $payload())->assertNotFound();
})->with(array_values(array_diff(array_keys(quoteRoutes()), ['store'])));

test('el permiso de presupuestar lo tienen Administrador y Técnico, y decidir también Recepción', function () {
    expect(P::WorkOrdersQuote->defaultRoles())->toHaveCount(2)
        ->and(P::WorkOrdersDecide->defaultRoles())->toHaveCount(3);
});
