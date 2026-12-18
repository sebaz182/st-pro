<?php

use App\Actions\WorkOrders\CreateWorkOrder;
use App\Enums\ActivityLog;
use App\Enums\PermissionName;
use App\Enums\WorkOrderStatus;
use App\Models\Client;
use App\Models\CommonFault;
use App\Models\Device;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\AppSettings;
use App\Support\PublicToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/Support.php';
require_once __DIR__.'/../Devices/Support.php';

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create();
    $this->client = Client::factory()->create();
});

test('ingresa un equipo: número, estado, línea de tiempo, token y código de retiro', function () {
    $payload = intakePayload($this->client);

    $this->actingAs($this->admin)->post(route('work-orders.store'), $payload)->assertSessionHasNoErrors();

    $order = WorkOrder::query()->firstOrFail();

    expect($order->number)->toBe(1)
        ->and($order->status)->toBe(WorkOrderStatus::Received)
        ->and($order->outcome)->toBeNull()
        ->and($order->client_id)->toBe($this->client->id)
        ->and($order->created_by)->toBe($this->admin->id)
        ->and($order->received_at)->not->toBeNull()
        ->and($order->pickup_code)->toHaveLength(6)
        ->and($order->public_token)->toHaveLength(43)
        ->and($order->public_token_hash)->toBe(PublicToken::hash($order->public_token))
        ->and($order->statusChanges)->toHaveCount(1)
        ->and($order->statusChanges->first()->from_status)->toBeNull()
        ->and($order->statusChanges->first()->to_status)->toBe('received')
        ->and($order->statusChanges->first()->changed_by)->toBe($this->admin->id);

    expect(DB::table('work_orders')->where('id', $order->id)->value('public_token'))->not->toContain($order->public_token);
});

test('al guardar redirige a la ficha con el diálogo de impresión', function () {
    $this->actingAs($this->admin)->post(route('work-orders.store'), intakePayload($this->client))
        ->assertRedirect(route('work-orders.show', ['workOrder' => 1, 'print' => 'intake']))
        ->assertSessionHas('success');
});

test('la numeración es correlativa, usa el número inicial configurado y no baja', function () {
    AppSettings::instance()->set('numbering.work_order_start', 500);

    foreach (range(1, 3) as $ignored) {
        $this->actingAs($this->admin)->post(route('work-orders.store'), intakePayload($this->client));
    }

    expect(WorkOrder::query()->orderBy('number')->pluck('number')->all())->toBe([500, 501, 502])
        ->and((int) DB::table('sequences')->where('name', 'work_orders')->value('last_value'))->toBe(502);

    // Changing the setting afterwards does not move a sequence that exists.
    AppSettings::instance()->set('numbering.work_order_start', 10);
    $this->actingAs($this->admin)->post(route('work-orders.store'), intakePayload($this->client));

    expect(WorkOrder::query()->max('number'))->toBe(503);
});

test('si el ingreso falla el número vuelve atrás: no quedan huecos', function () {
    $payload = intakePayload($this->client);
    $this->actingAs($this->admin)->post(route('work-orders.store'), $payload);

    // Fails after taking the number: the device of another client (checked inside the transaction).
    $other = Device::factory()->create();
    expect(fn () => app(CreateWorkOrder::class)->handle($this->admin, [...$payload, 'device_id' => $other->id]))
        ->toThrow(ValidationException::class);

    $this->actingAs($this->admin)->post(route('work-orders.store'), $payload);

    expect(WorkOrder::query()->orderBy('number')->pluck('number')->all())->toBe([1, 2])
        ->and((int) DB::table('sequences')->where('name', 'work_orders')->value('last_value'))->toBe(2);
});

test('una OT anulada conserva su número: el siguiente no lo reutiliza', function () {
    $this->actingAs($this->admin)->post(route('work-orders.store'), intakePayload($this->client));
    $first = WorkOrder::query()->firstOrFail();
    $this->post(route('work-orders.cancel', $first), ['reason' => 'Error de carga']);

    $this->post(route('work-orders.store'), intakePayload($this->client));

    expect(WorkOrder::query()->orderBy('number')->pluck('number')->all())->toBe([1, 2]);
});

test('un equipo de otro cliente da 422 y no crea nada', function () {
    $other = Device::factory()->create();

    $this->actingAs($this->admin)->post(route('work-orders.store'), intakePayload($this->client, $other))
        ->assertSessionHasErrors('device_id');

    expect(WorkOrder::query()->count())->toBe(0);
});

test('un cliente dado de baja no puede ingresar equipos', function () {
    $payload = intakePayload($this->client);
    $this->client->delete();

    $this->actingAs($this->admin)->post(route('work-orders.store'), $payload)->assertSessionHasErrors('client_id');

    expect(WorkOrder::query()->count())->toBe(0);
});

test('ingresa con equipo nuevo: lo crea para el cliente en la misma operación', function () {
    $device = devicePayload();

    $this->actingAs($this->admin)->post(route('work-orders.store'), [
        'client_id' => $this->client->id,
        'device' => $device,
        'problem_description' => 'Pantalla rota.',
    ])->assertSessionHasNoErrors();

    $order = WorkOrder::query()->firstOrFail();

    expect($order->device->client_id)->toBe($this->client->id)
        ->and($order->device->serial_number)->toBe('ABC-123 456')
        ->and(Device::query()->count())->toBe(1);
});

test('el equipo nuevo se valida con las reglas de devices.store', function () {
    $this->actingAs($this->admin)->post(route('work-orders.store'), [
        'client_id' => $this->client->id,
        'device' => [...devicePayload(), 'device_brand_id' => 999999],
        'problem_description' => 'Pantalla rota.',
    ])->assertSessionHasErrors('device.device_brand_id');

    expect(WorkOrder::query()->count())->toBe(0)->and(Device::query()->count())->toBe(0);
});

test('el equipo nuevo con serie conocida avisa y con confirmación se guarda', function () {
    $known = Device::factory()->create(['serial_number' => 'ZZ9999']);
    $device = devicePayload(['serial_number' => 'zz-9999']);
    $body = ['client_id' => $this->client->id, 'device' => $device, 'problem_description' => 'Falla'];

    $this->actingAs($this->admin)->post(route('work-orders.store'), $body)->assertSessionHasErrors('duplicates');
    expect(WorkOrder::query()->count())->toBe(0);

    $this->post(route('work-orders.store'), [...$body, 'device' => [...$device, 'confirm_duplicate' => true]])->assertSessionHasNoErrors();
    expect(WorkOrder::query()->count())->toBe(1)->and($known->exists)->toBeTrue();
});

test('hace falta un equipo existente o nuevo', function () {
    $this->actingAs($this->admin)->post(route('work-orders.store'), ['client_id' => $this->client->id, 'problem_description' => 'Falla'])
        ->assertSessionHasErrors(['device_id', 'device']);
});

test('copia el checklist, los accesorios y las fallas como snapshot', function () {
    $payload = intakePayload($this->client);
    $fault = CommonFault::factory()->create(['name' => 'No carga']);

    $this->actingAs($this->admin)->post(route('work-orders.store'), [...$payload, 'reported_fault_ids' => [$fault->id]]);

    $order = WorkOrder::query()->firstOrFail();

    expect($order->intake_checklist)->toEqual([
        ['key' => 'screen', 'label' => 'Pantalla', 'result' => 'works', 'note' => null],
        ['key' => 'charging', 'label' => 'Carga', 'result' => 'fails', 'note' => 'Conector flojo'],
    ])->and($order->accessories)->toBe(['Cargador'])
        ->and($order->reported_faults)->toBe([['id' => $fault->id, 'name' => 'No carga']]);

    // Editing the type or the fault afterwards does not touch the work order.
    $order->device->type->update(['intake_checklist' => [['key' => 'screen', 'label' => 'Otro nombre']], 'accessory_options' => ['Otro']]);
    $fault->update(['name' => 'Cambiada']);

    $fresh = $order->fresh();
    expect($fresh->intake_checklist[0]['label'])->toBe('Pantalla')
        ->and($fresh->reported_faults[0]['name'])->toBe('No carga')
        ->and($fresh->accessories)->toBe(['Cargador']);
});

test('los ítems sin marcar quedan en null y los ítems de otro tipo se rechazan', function () {
    $payload = intakePayload($this->client, null, ['intake_checklist' => [['key' => 'screen', 'result' => 'untested']]]);

    $this->actingAs($this->admin)->post(route('work-orders.store'), $payload);
    expect(WorkOrder::query()->firstOrFail()->intake_checklist[1]['result'])->toBeNull();

    $this->post(route('work-orders.store'), intakePayload($this->client, null, ['intake_checklist' => [['key' => 'otro', 'result' => 'works']]]))
        ->assertSessionHasErrors('intake_checklist.0.key');
});

test('un accesorio que no es del tipo se rechaza', function () {
    $this->actingAs($this->admin)->post(route('work-orders.store'), intakePayload($this->client, null, ['accessories' => ['Cohete']]))
        ->assertSessionHasErrors('accessories.0');
});

test('con checklist obligatorio, falta marcar un ítem da 422', function () {
    AppSettings::instance()->set('workshop.intake_checklist_required', true);
    $payload = intakePayload($this->client, null, ['intake_checklist' => [['key' => 'screen', 'result' => 'works']]]);

    $this->actingAs($this->admin)->post(route('work-orders.store'), $payload)->assertSessionHasErrors('intake_checklist');
    expect(WorkOrder::query()->count())->toBe(0);

    $complete = intakePayload($this->client);
    $this->post(route('work-orders.store'), $complete)->assertSessionHasNoErrors();
    expect(WorkOrder::query()->count())->toBe(1);
});

test('el monto del diagnóstico se copia de la configuración', function () {
    AppSettings::instance()->set('workshop.diagnosis_fee', 8000);

    $this->actingAs($this->admin)->post(route('work-orders.store'), intakePayload($this->client));

    $order = WorkOrder::query()->firstOrFail();
    expect((float) $order->diagnosis_fee)->toBe(8000.0)->and($order->diagnosis_fee_note)->toBeNull();
});

test('un monto distinto del configurado sin nota da 422; con nota se guarda', function () {
    AppSettings::instance()->set('workshop.diagnosis_fee', 8000);
    $payload = intakePayload($this->client, null, ['diagnosis_fee' => 0]);

    $this->actingAs($this->admin)->post(route('work-orders.store'), $payload)->assertSessionHasErrors('diagnosis_fee_note');
    expect(WorkOrder::query()->count())->toBe(0);

    $this->post(route('work-orders.store'), [...$payload, 'diagnosis_fee_note' => 'Cliente frecuente'])->assertSessionHasNoErrors();
    $order = WorkOrder::query()->firstOrFail();
    expect((float) $order->diagnosis_fee)->toBe(0.0)->and($order->diagnosis_fee_note)->toBe('Cliente frecuente');
});

test('el monto no se puede forzar por asignación masiva ni ser negativo', function () {
    $this->actingAs($this->admin)->post(route('work-orders.store'), intakePayload($this->client, null, ['diagnosis_fee' => -5]))
        ->assertSessionHasErrors('diagnosis_fee');
});

test('lo que no es fillable no entra por el cuerpo del pedido', function () {
    $this->actingAs($this->admin)->post(route('work-orders.store'), intakePayload($this->client, null, [
        'number' => 9999, 'status' => 'delivered', 'outcome' => 'repaired', 'public_token' => 'x', 'pickup_code' => 'AAAAAA',
        'technician_id' => User::factory()->technician()->create()->id,
    ]))->assertSessionHasNoErrors();

    $order = WorkOrder::query()->firstOrFail();
    expect($order->number)->toBe(1)
        ->and($order->status)->toBe(WorkOrderStatus::Received)
        ->and($order->outcome)->toBeNull()
        ->and($order->public_token)->not->toBe('x')
        ->and($order->pickup_code)->not->toBe('AAAAAA')
        ->and($order->technician_id)->toBeNull();
});

test('el código de retiro se genera solo si está habilitado', function () {
    AppSettings::instance()->set('workshop.pickup_code_enabled', false);

    $this->actingAs($this->admin)->post(route('work-orders.store'), intakePayload($this->client));

    expect(WorkOrder::query()->firstOrFail()->pickup_code)->toBeNull();
});

test('la contraseña se guarda cifrada y se valida según el tipo', function (string $type, string $value, bool $valid) {
    $response = $this->actingAs($this->admin)->post(route('work-orders.store'), intakePayload($this->client, null, [
        'device_password_type' => $type, 'device_password' => $value,
    ]));
    $valid ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('device_password');

    expect(WorkOrder::query()->count())->toBe($valid ? 1 : 0);

    if ($valid) {
        expect(DB::table('work_orders')->value('device_password'))->not->toContain($value)
            ->and(WorkOrder::query()->firstOrFail()->device_password)->toBe($value);
    }
})->with([
    'pin válido' => ['pin', '123456', true],
    'pin con letras' => ['pin', '12ab', false],
    'pin corto' => ['pin', '12', false],
    'patrón válido' => ['pattern', '1-5-9-6', true],
    'patrón con repetidos' => ['pattern', '1-5-1-6', false],
    'patrón corto' => ['pattern', '1-2-3', false],
    'patrón con un 0' => ['pattern', '0-1-2-3', false],
    'contraseña libre' => ['password', 'Mi clave #1', true],
]);

test('un tipo de bloqueo sin contraseña da 422', function () {
    $this->actingAs($this->admin)->post(route('work-orders.store'), intakePayload($this->client, null, ['device_password_type' => 'pin']))
        ->assertSessionHasErrors('device_password');
});

test('el log del ingreso no tiene la contraseña, el código de retiro ni el token', function () {
    $this->actingAs($this->admin)->post(route('work-orders.store'), intakePayload($this->client, null, [
        'device_password_type' => 'pin', 'device_password' => '987654',
    ]));

    $order = WorkOrder::query()->firstOrFail();
    $log = Activity::query()->where('subject_type', 'work_order')->where('subject_id', $order->id)->firstOrFail();
    $json = json_encode($log->properties);

    expect($log->log_name)->toBe(ActivityLog::Workshop->value)
        ->and($log->event)->toBe('created')
        ->and($json)->not->toContain('987654')
        ->and($json)->not->toContain($order->pickup_code)
        ->and($json)->not->toContain($order->public_token)
        ->and($json)->not->toContain('device_password"')
        ->and($json)->not->toContain('public_token');
});

test('para ingresar hace falta work_orders.create y work_orders.view', function () {
    $payload = intakePayload($this->client);

    $this->actingAs(orderUser())->post(route('work-orders.store'), $payload)->assertForbidden();
    $this->actingAs(orderUser([PermissionName::WorkOrdersCreate], withView: false))->post(route('work-orders.store'), $payload)->assertForbidden();
    $this->actingAs(orderUser([PermissionName::WorkOrdersCreate]))->post(route('work-orders.store'), $payload)->assertRedirect();
});

test('un invitado va al login', function () {
    $this->post(route('work-orders.store'), [])->assertRedirect(route('login'));
});

test('el formulario de ingreso precarga cliente y equipo y trae las opciones', function () {
    $device = Device::factory()->forClient($this->client)->create();
    AppSettings::instance()->set('workshop.diagnosis_fee', 1500);

    $this->actingAs($this->admin)->get(route('work-orders.create', ['client' => $this->client->id, 'device' => $device->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('work-orders/Create')
            ->where('client.id', $this->client->id)
            ->where('device_id', $device->id)
            ->has('devices', 1)
            ->has('options.types')
            ->where('defaults.diagnosis_fee', 1500)
            ->where('duplicates', []));

    // A device of another client is not preselected.
    $other = Device::factory()->create();
    $this->get(route('work-orders.create', ['client' => $this->client->id, 'device' => $other->id]))
        ->assertInertia(fn ($page) => $page->where('device_id', null));
});

test('la búsqueda de clientes del ingreso trae hasta 10 y pide work_orders.create', function () {
    Client::factory()->count(12)->create(['name' => 'Pérez Juan']);

    $this->actingAs($this->admin)->getJson(route('work-orders.lookup.clients', ['q' => 'perez']))
        ->assertOk()->assertJsonCount(10, 'clients')
        ->assertJsonStructure(['clients' => [['id', 'name', 'mobile_phone', 'email', 'document']]]);

    $this->getJson(route('work-orders.lookup.clients', ['q' => 'p']))->assertOk()->assertJsonCount(0, 'clients');

    $this->actingAs(orderUser())->getJson(route('work-orders.lookup.clients', ['q' => 'perez']))->assertForbidden();
});

test('los equipos del cliente para el ingreso', function () {
    Device::factory()->forClient($this->client)->count(2)->create();
    Device::factory()->create();

    $this->actingAs($this->admin)->getJson(route('work-orders.lookup.devices', ['client' => $this->client->id]))
        ->assertOk()->assertJsonCount(2, 'devices')
        ->assertJsonStructure(['devices' => [['id', 'name', 'type', 'device_type_id', 'serial_label', 'serial_number']]]);

    $this->getJson(route('work-orders.lookup.devices', ['client' => 999999]))->assertNotFound();
    $this->actingAs(orderUser())->getJson(route('work-orders.lookup.devices', ['client' => $this->client->id]))->assertForbidden();
});
