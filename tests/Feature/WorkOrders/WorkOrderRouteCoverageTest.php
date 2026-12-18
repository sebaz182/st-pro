<?php

use App\Actions\WorkOrders\CreateWorkOrder;
use App\Enums\DocumentKind;
use App\Enums\PermissionName as P;
use App\Models\Client;
use App\Models\User;
use Illuminate\Support\Facades\Route;

require_once __DIR__.'/Support.php';
require_once dirname(__DIR__).'/Quotes/Support.php';

beforeEach(function () {
    seedPermissions();
});

/**
 * Routes outside the main matrix (they need a stored document or a real order).
 *
 * @return array<string, array{0: string, 1: P}>
 */
function documentRoutes(): array
{
    return [
        'documents.show' => ['GET', P::WorkOrdersView],
        'intake-receipt.regenerate' => ['POST', P::WorkOrdersUpdate],
        'label' => ['GET', P::WorkOrdersView],
        'public-link.regenerate' => ['POST', P::WorkOrdersUpdate],
    ];
}

test('comprobante, etiqueta y link público: 403 sin permiso, 403 sin ver y redirección de invitados', function (string $name) {
    [$method, $permission] = documentRoutes()[$name];
    $admin = User::factory()->admin()->create();
    $order = app(CreateWorkOrder::class)->handle($admin, intakePayload(Client::factory()->create()));
    $document = $order->latestDocument(DocumentKind::IntakeReceipt);
    $url = $name === 'documents.show'
        ? route('work-orders.documents.show', [$order, $document])
        : route("work-orders.{$name}", $order);

    $this->actingAs(userWithAllPermissionsExcept($permission))->json($method, $url)->assertForbidden();
    $this->actingAs(userWithAllPermissionsExcept(P::WorkOrdersView))->json($method, $url)->assertForbidden();
    expect($this->actingAs(userWithPermissions([P::WorkOrdersView, $permission]))->json($method, $url)->status())->not->toBe(403);

    auth()->logout();
    expect($this->json($method, $url)->status())->toBeIn([401, 302]);
})->with(array_keys(documentRoutes()));

test('toda ruta work-orders.* tiene su chequeo de 403 en la matriz o en las rutas de documentos', function () {
    $covered = array_merge(
        array_map(fn ($k) => "work-orders.{$k}", array_keys(permissionMatrix())),
        array_map(fn ($k) => "work-orders.{$k}", array_keys(documentRoutes())),
        ['work-orders.short'],
        array_map(fn ($k) => "work-orders.quotes.{$k}", array_keys(quoteRoutes())),
    );
    $named = collect(Route::getRoutes()->getRoutes())
        ->map(fn ($r) => $r->getName())
        ->filter(fn ($n) => str_starts_with((string) $n, 'work-orders.'))
        ->all();

    expect(array_values(array_diff($named, $covered)))->toBe([]);
});
