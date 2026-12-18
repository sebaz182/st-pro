<?php

use App\Enums\DefaultRole;
use App\Models\Client;
use App\Models\Device;
use App\Models\Document;
use App\Models\Role;
use App\Models\WorkOrder;
use App\Models\WorkOrderNote;
use Database\Seeders\DefaultRolesSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

const STEP4_PERMISSIONS = [
    'work_orders.assign', 'work_orders.diagnose', 'work_orders.decide', 'work_orders.cancel',
    'work_orders.view_password', 'work_orders.history', 'work_orders.notes_all',
];

function runStep4Migration(): void
{
    (require database_path('migrations/2026_12_21_100005_grant_work_orders_step4_permissions_to_default_roles.php'))->up();
    app(PermissionRegistrar::class)->forgetCachedPermissions();
}

test('la migración de permisos otorga a cada rol por defecto buscándolo por key', function () {
    seedPermissions();
    app(DefaultRolesSeeder::class)->run();

    runStep4Migration();

    $names = fn (DefaultRole $key) => Role::findByKey($key)->permissions()->where('name', 'like', 'work_orders.%')->pluck('name')->sort()->values()->all();

    expect($names(DefaultRole::Admin))->toContain(...STEP4_PERMISSIONS)
        ->and($names(DefaultRole::Reception))->toContain('work_orders.assign', 'work_orders.decide', 'work_orders.cancel')
        ->and($names(DefaultRole::Reception))->not->toContain('work_orders.diagnose', 'work_orders.view_password', 'work_orders.history', 'work_orders.notes_all')
        ->and($names(DefaultRole::Technician))->toContain('work_orders.diagnose', 'work_orders.decide', 'work_orders.view_password', 'work_orders.history')
        ->and($names(DefaultRole::Technician))->not->toContain('work_orders.assign', 'work_orders.cancel', 'work_orders.notes_all');
});

test('la migración no repone un permiso que el administrador ya quitó cuando no se vuelve a correr, y es idempotente', function () {
    seedPermissions();
    app(DefaultRolesSeeder::class)->run();
    runStep4Migration();
    runStep4Migration();

    expect(DB::table('permissions')->whereIn('name', STEP4_PERMISSIONS)->count())->toBe(7);

    Role::findByKey(DefaultRole::Reception)->revokePermissionTo('work_orders.cancel');
    app(DefaultRolesSeeder::class)->run();

    expect(Role::findByKey(DefaultRole::Reception)->fresh()->hasPermissionTo('work_orders.cancel'))->toBeFalse();
});

test('la factory tiene un estado por cada estado de la OT', function (string $state, string $status) {
    $order = WorkOrder::factory()->{$state}()->create();

    expect($order->fresh()->status->value)->toBe($status)
        ->and($order->client_id)->toBe($order->device->client_id);
})->with([
    ['received', 'received'],
    ['inDiagnosis', 'in_diagnosis'],
    ['awaitingApproval', 'awaiting_approval'],
    ['inRepair', 'in_repair'],
    ['waitingParts', 'waiting_parts'],
    ['readyForPickup', 'ready_for_pickup'],
    ['delivered', 'delivered'],
    ['abandoned', 'abandoned'],
    ['cancelled', 'cancelled'],
]);

test('la contraseña, el código y el token se guardan cifrados y no salen en la serialización', function () {
    $order = WorkOrder::factory()->withDevicePassword('pin', '4821')->withPickupCode('K7M4P2')->create();

    $raw = DB::table('work_orders')->where('id', $order->id)->first();

    expect($raw->device_password)->not->toContain('4821')
        ->and($raw->pickup_code)->not->toContain('K7M4P2')
        ->and($order->fresh()->device_password)->toBe('4821')
        ->and($order->fresh()->pickup_code)->toBe('K7M4P2')
        ->and($order->fresh()->public_token)->toHaveLength(40)
        ->and(hash('sha256', $order->fresh()->public_token))->toBe($raw->public_token_hash)
        ->and($order->toArray())->not->toHaveKeys(['device_password', 'pickup_code', 'public_token', 'public_token_hash']);
});

test('status y outcome no son asignables en masa', function () {
    $order = WorkOrder::factory()->create();
    $order->fill(['status' => 'delivered', 'outcome' => 'repaired', 'diagnosis_fee' => 99, 'public_token_hash' => 'x']);

    expect($order->status->value)->toBe('received')->and($order->outcome)->toBeNull()
        ->and((float) $order->diagnosis_fee)->toBe(0.0);
});

test('el número es único y la ruta usa el número', function () {
    $order = WorkOrder::factory()->create();

    expect($order->getRouteKeyName())->toBe('number');

    expect(fn () => WorkOrder::factory()->create(['number' => $order->number]))->toThrow(QueryException::class);
});

test('no se puede borrar un cliente ni un equipo con órdenes de trabajo', function () {
    $order = WorkOrder::factory()->create();

    expect(fn () => DB::table('devices')->where('id', $order->device_id)->delete())->toThrow(QueryException::class)
        ->and(fn () => DB::table('clients')->where('id', $order->client_id)->delete())->toThrow(QueryException::class);
});

test('las notas y los cambios de estado se borran en cascada con la OT y la OT usa soft delete', function () {
    $order = WorkOrder::factory()->create();
    WorkOrderNote::factory()->create(['work_order_id' => $order->id]);
    $order->statusChanges()->create(['from_status' => null, 'to_status' => 'received']);

    $order->delete();
    expect(WorkOrder::withTrashed()->find($order->id))->not->toBeNull();

    DB::table('work_orders')->where('id', $order->id)->delete();

    expect(DB::table('work_order_notes')->count())->toBe(0)
        ->and(DB::table('work_order_status_changes')->count())->toBe(0);
});

test('el documento es inmutable y se asocia a la OT por el alias', function () {
    $order = WorkOrder::factory()->create();
    $document = Document::factory()->forWorkOrder($order)->create();

    expect($order->documents()->count())->toBe(1)
        ->and($document->documentable->is($order))->toBeTrue()
        ->and(DB::table('documents')->value('documentable_type'))->toBe('work_order')
        ->and(fn () => $document->update(['size' => 1]))->toThrow(LogicException::class)
        ->and(fn () => $document->delete())->toThrow(LogicException::class);
});

test('el código de la OT usa el prefijo configurado y seis dígitos', function () {
    expect(WorkOrder::factory()->make(['number' => 123])->code)->toBe('OT-000123');
});

test('las relaciones de cliente, equipo y técnico encuentran la OT', function () {
    $client = Client::factory()->create();
    $device = Device::factory()->forClient($client)->create();
    $order = WorkOrder::factory()->forDevice($device)->inDiagnosis()->create();

    expect($client->workOrders()->pluck('id')->all())->toBe([$order->id])
        ->and($device->workOrders()->pluck('id')->all())->toBe([$order->id])
        ->and($order->technician->assignedWorkOrders()->pluck('id')->all())->toBe([$order->id]);
});

test('el DemoSeeder crea OT en varios estados y deja la secuencia al día', function () {
    app(DemoSeeder::class)->run();

    expect(WorkOrder::query()->distinct()->pluck('status')->count())->toBeGreaterThanOrEqual(8)
        ->and((int) DB::table('sequences')->where('name', 'work_orders')->value('last_value'))->toBe((int) WorkOrder::max('number'));
});
