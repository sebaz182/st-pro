<?php

use App\Enums\PermissionName;
use App\Models\Client;
use App\Models\Device;
use App\Models\DeviceBrand;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\AppSettings;
use App\Support\BusinessClock;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create();
});

/**
 * @param  array<string, mixed>  $query
 * @return list<string> codes of the page, in order
 */
function listed(array $query = []): array
{
    $response = test()->get(route('work-orders.index', $query))->assertOk();

    return collect($response->inertiaProps('orders.data'))->pluck('code')->all();
}

test('el listado trae las abiertas por defecto, paginado y solo con los campos de la pantalla', function () {
    WorkOrder::factory()->received()->count(16)->create();
    WorkOrder::factory()->delivered()->create();
    WorkOrder::factory()->cancelled()->create();

    $this->actingAs($this->admin)->get(route('work-orders.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('work-orders/Index')
            ->where('orders.total', 16)
            ->where('orders.per_page', 15)
            ->has('orders.data', 15)
            ->where('filters.tab', 'open')
            ->has('tabs', 7)
            ->has('orders.data.0', fn (Assert $row) => $row
                ->hasAll(['id', 'number', 'code', 'url', 'client', 'client_mobile', 'device', 'device_type', 'technician', 'status', 'status_label', 'outcome', 'outcome_label', 'received_at', 'estimated_delivery_on', 'overdue', 'quote_expired', 'days_in_status'])));
});

test('el listado no manda la contraseña, el código de retiro ni el token', function () {
    WorkOrder::factory()->received()->withDevicePassword('pin', '1357')->withPickupCode('Z9Y8X7')->create();

    $html = $this->actingAs($this->admin)->get(route('work-orders.index'))->getContent();

    expect($html)->not->toContain('1357')->and($html)->not->toContain('Z9Y8X7')->and($html)->not->toContain('public_token')->and($html)->not->toContain('device_password');
});

test('las pestañas filtran por estado', function (string $tab, array $expected) {
    $orders = [
        'received' => WorkOrder::factory()->received()->create(),
        'in_diagnosis' => WorkOrder::factory()->inDiagnosis()->create(),
        'awaiting_approval' => WorkOrder::factory()->awaitingApproval()->create(),
        'in_repair' => WorkOrder::factory()->inRepair()->create(),
        'waiting_parts' => WorkOrder::factory()->waitingParts()->create(),
        'ready_for_pickup' => WorkOrder::factory()->readyForPickup()->create(),
        'delivered' => WorkOrder::factory()->delivered()->create(),
        'abandoned' => WorkOrder::factory()->abandoned()->create(),
        'cancelled' => WorkOrder::factory()->cancelled()->create(),
    ];

    $codes = collect($expected)->map(fn (string $state) => $orders[$state]->code)->sort()->values()->all();

    $this->actingAs($this->admin);
    expect(collect(listed(['tab' => $tab]))->sort()->values()->all())->toBe($codes);
})->with([
    'abiertas' => ['open', ['received', 'in_diagnosis', 'awaiting_approval', 'in_repair', 'waiting_parts', 'ready_for_pickup', 'abandoned']],
    'para diagnosticar' => ['to_diagnose', ['received', 'in_diagnosis']],
    'esperando aprobación' => ['awaiting_approval', ['awaiting_approval']],
    'en reparación' => ['in_repair', ['in_repair', 'waiting_parts']],
    'listas' => ['ready', ['ready_for_pickup']],
    'abandonadas' => ['abandoned', ['abandoned']],
    'todas' => ['all', ['received', 'in_diagnosis', 'awaiting_approval', 'in_repair', 'waiting_parts', 'ready_for_pickup', 'delivered', 'abandoned', 'cancelled']],
]);

test('una pestaña inválida cae en abiertas', function () {
    WorkOrder::factory()->delivered()->create();

    $this->actingAs($this->admin)->get(route('work-orders.index', ['tab' => 'x']))->assertInertia(fn (Assert $page) => $page->where('filters.tab', 'open')->where('orders.total', 0));
});

test('busca por número en sus formas y un número exacto va primero', function () {
    $target = WorkOrder::factory()->received()->create(['number' => 123]);
    $other = WorkOrder::factory()->received()->create(['number' => 124]);

    $this->actingAs($this->admin);

    foreach (['OT-000123', 'ot123', '123', 'OT 123', ' 000123 '] as $term) {
        expect(listed(['q' => $term]))->toBe([$target->code], $term);
    }

    // With the prefix configured by the business.
    AppSettings::instance()->set('numbering.work_order_prefix', 'ST-');
    expect(listed(['q' => 'ST-000124']))->toBe([$other->code]);
});

test('un número exacto va antes que las demás coincidencias', function () {
    $client = Client::factory()->create(['mobile_phone' => '11 4444-5555']);
    $byPhone = WorkOrder::factory()->forClient($client)->received()->create(['number' => 50]);
    $exact = WorkOrder::factory()->received()->create(['number' => 4444]);

    $this->actingAs($this->admin);
    expect(listed(['q' => '4444']))->toBe([$exact->code, $byPhone->code]);
});

test('busca por celular del cliente, nombre, serie o IMEI y marca', function () {
    $client = Client::factory()->create(['name' => 'Rodríguez Ana', 'mobile_phone' => '11 2345-6789']);
    $device = Device::factory()->forClient($client)->create(['serial_number' => 'SN-ABC-99']);
    $byClient = WorkOrder::factory()->forDevice($device)->received()->create();
    WorkOrder::factory()->received()->create();

    $brand = DeviceBrand::factory()->create(['name' => 'Zonda']);
    $branded = WorkOrder::factory()->forClient(Client::factory()->create())->received()->create();
    $branded->device->update(['device_brand_id' => $brand->id]);

    $this->actingAs($this->admin);

    expect(listed(['q' => '2345-6789']))->toBe([$byClient->code])
        ->and(listed(['q' => '1123456789']))->toBe([$byClient->code])
        ->and(listed(['q' => 'rodriguez']))->toBe([$byClient->code])
        ->and(listed(['q' => 'sn abc 99']))->toBe([$byClient->code])
        ->and(listed(['q' => 'zonda']))->toBe([$branded->code]);
});

test('también encuentra OT de clientes dados de baja', function () {
    $order = WorkOrder::factory()->received()->create();
    $order->client->delete();

    $this->actingAs($this->admin);
    expect(listed(['q' => $order->client->name]))->toBe([$order->code]);
});

test('"Atrasadas": fecha tentativa pasada y no lista', function () {
    $late = WorkOrder::factory()->inRepair()->create(['estimated_delivery_on' => BusinessClock::today()->subDay()->toDateString()]);
    WorkOrder::factory()->inRepair()->create(['estimated_delivery_on' => BusinessClock::today()->toDateString()]);
    WorkOrder::factory()->readyForPickup()->create(['estimated_delivery_on' => BusinessClock::today()->subDays(5)->toDateString()]);
    WorkOrder::factory()->received()->create(['estimated_delivery_on' => null]);

    $this->actingAs($this->admin);
    expect(listed(['overdue' => 1]))->toBe([$late->code]);

    $this->get(route('work-orders.index', ['tab' => 'all']))->assertInertia(fn (Assert $page) => $page->where('orders.data.0.overdue', fn ($v) => is_bool($v)));
});

test('la fila marca "atrasada"', function () {
    WorkOrder::factory()->inRepair()->create(['estimated_delivery_on' => BusinessClock::today()->subDays(2)->toDateString()]);

    $this->actingAs($this->admin)->get(route('work-orders.index'))->assertInertia(fn (Assert $page) => $page->where('orders.data.0.overdue', true));
});

test('"Mis OT" y el filtro por técnico', function () {
    $me = userWithPermissions([PermissionName::WorkOrdersView], User::factory()->technician()->create());
    $mine = WorkOrder::factory()->inDiagnosis()->create(['technician_id' => $me->id]);
    $theirs = WorkOrder::factory()->inDiagnosis()->create();
    WorkOrder::factory()->received()->create();

    $this->actingAs($me);
    expect(listed(['mine' => 1]))->toBe([$mine->code])
        ->and(listed(['technician' => $theirs->technician_id]))->toBe([$theirs->code]);
});

test('filtra por fecha de ingreso en la zona del negocio (desde y hasta incluidos)', function () {
    $in = WorkOrder::factory()->received()->create(['received_at' => BusinessClock::localDay('2026-03-10')->addHours(23)->utc()]);
    WorkOrder::factory()->received()->create(['received_at' => BusinessClock::localDay('2026-03-09')->addHours(23)->utc()]);
    WorkOrder::factory()->received()->create(['received_at' => BusinessClock::localDay('2026-03-11')->utc()]);

    $this->actingAs($this->admin);
    expect(listed(['from' => '2026-03-10', 'to' => '2026-03-10']))->toBe([$in->code])
        ->and(listed(['from' => 'no-es-fecha', 'to' => '2026-02-30']))->toHaveCount(3);
});

test('ordena por número o por ingreso', function () {
    $a = WorkOrder::factory()->received()->create(['number' => 10, 'received_at' => now()->subDays(1)]);
    $b = WorkOrder::factory()->received()->create(['number' => 20, 'received_at' => now()->subDays(5)]);

    $this->actingAs($this->admin);
    expect(listed())->toBe([$b->code, $a->code])
        ->and(listed(['sort' => 'number', 'direction' => 'asc']))->toBe([$a->code, $b->code])
        ->and(listed(['sort' => 'received_at', 'direction' => 'desc']))->toBe([$a->code, $b->code])
        ->and(listed(['sort' => 'status; drop table', 'direction' => 'sideways']))->toBe([$b->code, $a->code]);
});

test('el listado no hace consultas por fila (sin N+1)', function () {
    WorkOrder::factory()->inDiagnosis()->count(3)->create();
    $this->actingAs($this->admin);
    $this->get(route('work-orders.index'))->assertOk(); // warms up permissions and settings

    DB::enableQueryLog();
    $this->get(route('work-orders.index'))->assertOk();
    $few = count(DB::getQueryLog());

    DB::flushQueryLog();
    WorkOrder::factory()->inDiagnosis()->count(10)->create();
    DB::flushQueryLog();
    $this->get(route('work-orders.index'))->assertOk();
    $many = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($many)->toBe($few);
});

test('sin work_orders.view el listado y la ficha dan 403', function () {
    $order = WorkOrder::factory()->received()->create();
    $user = orderUser([PermissionName::WorkOrdersCreate], withView: false);

    $this->actingAs($user)->get(route('work-orders.index'))->assertForbidden();
    $this->get(route('work-orders.show', $order))->assertForbidden();
});

test('la pestaña OT del cliente y la del equipo traen las OT, con total y alta con precarga', function () {
    $client = Client::factory()->create();
    $device = Device::factory()->forClient($client)->create();
    $order = WorkOrder::factory()->forDevice($device)->inDiagnosis()->create();
    WorkOrder::factory()->create();

    $this->actingAs($this->admin)->get(route('clients.show', $client))->assertInertia(fn (Assert $page) => $page
        ->where('tabs.work_orders.status', 'ready')
        ->where('tabs.work_orders.total', 1)
        ->where('tabs.work_orders.items.0.code', $order->code)
        ->where('tabs.work_orders.items.0.status_label', 'En diagnóstico')
        ->where('tabs.work_orders.create_url', route('work-orders.create', ['client' => $client->id]))
        ->where('open_work_orders_count', 1));

    $this->get(route('devices.show', $device))->assertInertia(fn (Assert $page) => $page
        ->where('work_orders.status', 'ready')
        ->where('work_orders.items.0.code', $order->code)
        ->where('work_orders.create_url', route('work-orders.create', ['client' => $client->id, 'device' => $device->id])));
});

test('la pestaña OT no trae datos a quien no tiene work_orders.view ni alta a quien no puede crear', function () {
    $client = Client::factory()->create();
    WorkOrder::factory()->forClient($client)->received()->create();
    $viewer = userWithPermissions([PermissionName::ClientsView, PermissionName::WorkOrdersView]);

    $this->actingAs($viewer)->get(route('clients.show', $client))->assertInertia(fn (Assert $page) => $page
        ->has('tabs.work_orders.items', 1)->where('tabs.work_orders.create_url', null));

    $clientsOnly = userWithPermissions([PermissionName::ClientsView]);
    $this->actingAs($clientsOnly)->get(route('clients.show', $client))->assertInertia(fn (Assert $page) => $page
        ->has('tabs.work_orders.items', 0)->where('tabs.work_orders.total', 0));
});

test('openWorkOrdersCount cuenta solo las abiertas y la baja del cliente avisa', function () {
    $client = Client::factory()->create();
    WorkOrder::factory()->forClient($client)->received()->create();
    WorkOrder::factory()->forClient($client)->readyForPickup()->create();
    WorkOrder::factory()->forClient($client)->delivered()->create();
    WorkOrder::factory()->forClient($client)->cancelled()->create();

    expect($client->openWorkOrdersCount())->toBe(2);

    $this->actingAs($this->admin)->delete(route('clients.destroy', $client))
        ->assertSessionHas('success', __('clients.flash.deleted_with_open_orders', ['count' => 2]));
});
