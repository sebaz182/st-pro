<?php

use App\Enums\PermissionName;
use App\Enums\WorkOrderStatus;
use App\Models\Client;
use App\Models\Device;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderNote;
use App\Support\BusinessClock;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/Support.php';

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create();
});

// ---------------------------------------------------------------------------
// Edit of the intake data
// ---------------------------------------------------------------------------

function editPayload(WorkOrder $order, array $overrides = []): array
{
    return [
        'problem_description' => 'Falla corregida.',
        'intake_checklist' => [['key' => 'screen', 'result' => 'fails', 'note' => 'Con líneas']],
        'accessories' => ['Cargador'],
        ...$overrides,
    ];
}

test('edita los datos de ingreso, incluido el checklist, y queda en el log', function () {
    $order = WorkOrder::factory()->received()->create();
    $type = $order->device->type;
    $type->update(['intake_checklist' => [['key' => 'screen', 'label' => 'Pantalla'], ['key' => 'charging', 'label' => 'Carga']], 'accessory_options' => ['Cargador']]);
    $order->update(['intake_checklist' => [
        ['key' => 'screen', 'label' => 'Pantalla vieja', 'result' => 'works', 'note' => null],
        ['key' => 'charging', 'label' => 'Carga', 'result' => 'fails', 'note' => null],
    ]]);

    $this->actingAs($this->admin)->put(route('work-orders.update', $order), editPayload($order, ['physical_condition' => 'Golpeado']))
        ->assertRedirect(route('work-orders.show', $order))->assertSessionHas('success');

    $order->refresh();
    expect($order->problem_description)->toBe('Falla corregida.')
        ->and($order->physical_condition)->toBe('Golpeado')
        // The label of the snapshot stays: it is not read again from the type.
        ->and($order->intake_checklist[0])->toEqual(['key' => 'screen', 'label' => 'Pantalla vieja', 'result' => 'fails', 'note' => 'Con líneas'])
        ->and($order->status)->toBe(WorkOrderStatus::Received)
        ->and($order->updated_by)->toBe($this->admin->id);

    $log = Activity::query()->where('subject_type', 'work_order')->where('event', 'updated')->latest('id')->firstOrFail();
    expect($log->properties['attributes'])->toHaveKeys(['problem_description', 'intake_checklist']);
});

test('no se puede cambiar el cliente, el estado ni el número editando', function () {
    $order = WorkOrder::factory()->received()->create();
    $other = Client::factory()->create();

    $this->actingAs($this->admin)->put(route('work-orders.update', $order), editPayload($order, [
        'client_id' => $other->id, 'status' => 'delivered', 'number' => 777, 'diagnosis_fee' => 99, 'technician_id' => User::factory()->technician()->create()->id,
    ]))->assertSessionHasNoErrors();

    $fresh = $order->fresh();
    expect($fresh->client_id)->toBe($order->client_id)
        ->and($fresh->status)->toBe(WorkOrderStatus::Received)
        ->and($fresh->number)->toBe($order->number)
        ->and((float) $fresh->diagnosis_fee)->toBe(0.0)
        ->and($fresh->technician_id)->toBeNull();
});

test('el equipo se puede cambiar por otro del mismo cliente, no de otro cliente', function () {
    $order = WorkOrder::factory()->received()->create();
    $mine = Device::factory()->forClient($order->client)->create();
    $foreign = Device::factory()->create();

    $this->actingAs($this->admin)->put(route('work-orders.update', $order), editPayload($order, ['device_id' => $foreign->id, 'intake_checklist' => []]))
        ->assertSessionHasErrors('device_id');
    expect($order->fresh()->device_id)->not->toBe($foreign->id);

    $this->put(route('work-orders.update', $order), ['problem_description' => 'Falla', 'device_id' => $mine->id])->assertSessionHasNoErrors();
    expect($order->fresh()->device_id)->toBe($mine->id);
});

test('al editar se puede cargar un equipo nuevo del mismo cliente', function () {
    $order = WorkOrder::factory()->received()->create();
    require_once __DIR__.'/../Devices/Support.php';

    $this->actingAs($this->admin)->put(route('work-orders.update', $order), [
        'problem_description' => 'Falla', 'device' => devicePayload(),
    ])->assertSessionHasNoErrors();

    $device = $order->fresh()->device;
    expect($device->client_id)->toBe($order->client_id)->and($device->id)->not->toBe($order->getOriginal('device_id'));
});

test('la contraseña se reemplaza, se conserva si no viene y se quita a pedido', function () {
    $order = WorkOrder::factory()->received()->withDevicePassword('pin', '1111')->create();

    $this->actingAs($this->admin)->put(route('work-orders.update', $order), ['problem_description' => 'Falla']);
    expect($order->fresh()->device_password)->toBe('1111');

    $this->put(route('work-orders.update', $order), ['problem_description' => 'Falla', 'device_password_type' => 'pin', 'device_password' => '2222']);
    expect($order->fresh()->device_password)->toBe('2222');

    $this->put(route('work-orders.update', $order), ['problem_description' => 'Falla', 'remove_device_password' => true]);
    $fresh = $order->fresh();
    expect($fresh->device_password)->toBeNull()->and($fresh->device_password_type)->toBeNull();
});

test('el log de una edición con contraseña no la contiene', function () {
    $order = WorkOrder::factory()->received()->create();

    $this->actingAs($this->admin)->put(route('work-orders.update', $order), ['problem_description' => 'Falla', 'device_password_type' => 'password', 'device_password' => 'SuperSecreta99']);

    $json = Activity::query()->where('subject_type', 'work_order')->get()->map(fn ($a) => json_encode($a->properties))->implode('');
    expect($json)->not->toContain('SuperSecreta99')->and($json)->not->toContain('device_password"');
});

test('no se edita una OT cerrada', function (string $state) {
    $order = WorkOrder::factory()->{$state}()->create();

    $this->actingAs($this->admin)->putJson(route('work-orders.update', $order), editPayload($order))->assertStatus(422)->assertJsonValidationErrors('work_order');
})->with(['delivered', 'cancelled']);

test('la pantalla de edición no recibe la contraseña', function () {
    $order = WorkOrder::factory()->received()->withDevicePassword('pin', '5566')->withPickupCode('ABC234')->create();

    $response = $this->actingAs($this->admin)->get(route('work-orders.edit', $order))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('work-orders/Edit')
            ->where('work_order.has_password', true)
            ->where('work_order.password_type', 'pin')
            ->where('work_order.editable', true)
            ->has('options.types'));

    expect($response->getContent())->not->toContain('5566')->and($response->getContent())->not->toContain('ABC234')->and($response->getContent())->not->toContain($order->public_token);
});

// ---------------------------------------------------------------------------
// Assignment
// ---------------------------------------------------------------------------

test('asigna y desasigna un técnico', function () {
    $order = WorkOrder::factory()->received()->create();
    $tech = User::factory()->technician()->create();

    $this->actingAs($this->admin)->post(route('work-orders.assign', $order), ['technician_id' => $tech->id])->assertSessionHasNoErrors();
    expect($order->fresh()->technician_id)->toBe($tech->id);

    $this->post(route('work-orders.assign', $order), ['technician_id' => null])->assertSessionHasNoErrors();
    expect($order->fresh()->technician_id)->toBeNull();
});

test('un técnico no asignable da 422: sin marca, inactivo o pendiente', function (Closure $make) {
    $order = WorkOrder::factory()->received()->create();
    $user = $make();

    $this->actingAs($this->admin)->post(route('work-orders.assign', $order), ['technician_id' => $user->id])->assertSessionHasErrors('technician_id');
    expect($order->fresh()->technician_id)->toBeNull();
})->with([
    'no es técnico' => [fn () => User::factory()->create()],
    'desactivado' => [fn () => User::factory()->technician()->inactive()->create()],
    'invitación pendiente' => [fn () => User::factory()->technician()->pending()->create()],
]);

test('la asignación pide el campo técnico', function () {
    $order = WorkOrder::factory()->received()->create();

    $this->actingAs($this->admin)->post(route('work-orders.assign', $order), [])->assertSessionHasErrors('technician_id');
});

test('no se asigna en una OT cerrada', function () {
    $order = WorkOrder::factory()->cancelled()->create();

    $this->actingAs($this->admin)->postJson(route('work-orders.assign', $order), ['technician_id' => null])->assertStatus(422);
});

// ---------------------------------------------------------------------------
// Diagnosis and estimated delivery
// ---------------------------------------------------------------------------

test('guarda el diagnóstico y la fecha tentativa', function (string $state) {
    $order = WorkOrder::factory()->{$state}()->create(['diagnosis' => null, 'estimated_delivery_on' => null]);
    $date = BusinessClock::today()->addDays(4)->toDateString();

    $this->actingAs($this->admin)->put(route('work-orders.diagnosis', $order), ['diagnosis' => 'Conector dañado', 'estimated_delivery_on' => $date])
        ->assertSessionHasNoErrors();

    $order->refresh();
    expect($order->diagnosis)->toBe('Conector dañado')
        ->and($order->estimated_delivery_on->toDateString())->toBe($date)
        ->and($order->diagnosed_by)->toBe($this->admin->id)
        ->and($order->diagnosed_at)->not->toBeNull();
})->with(['inDiagnosis', 'inRepair', 'waitingParts']);

test('el diagnóstico exige texto y una fecha de hoy en adelante', function () {
    $order = WorkOrder::factory()->inDiagnosis()->create();

    $this->actingAs($this->admin)->put(route('work-orders.diagnosis', $order), [])->assertSessionHasErrors(['diagnosis', 'estimated_delivery_on']);
    $this->put(route('work-orders.diagnosis', $order), ['diagnosis' => 'x', 'estimated_delivery_on' => BusinessClock::today()->subDay()->toDateString()])
        ->assertSessionHasErrors('estimated_delivery_on');
    $this->put(route('work-orders.diagnosis', $order), ['diagnosis' => 'x', 'estimated_delivery_on' => BusinessClock::today()->toDateString()])
        ->assertSessionHasNoErrors();
});

test('el diagnóstico no se edita en recibida, esperando aprobación ni lista: 409', function (string $state) {
    $order = WorkOrder::factory()->{$state}()->create();

    $this->actingAs($this->admin)->putJson(route('work-orders.diagnosis', $order), ['diagnosis' => 'x', 'estimated_delivery_on' => BusinessClock::today()->addDay()->toDateString()])
        ->assertStatus(409);
})->with(['received', 'awaitingApproval', 'readyForPickup']);

test('cambiar la fecha tentativa deja un evento con la anterior y la nueva', function () {
    $order = WorkOrder::factory()->inRepair()->create(['estimated_delivery_on' => BusinessClock::today()->addDays(2)->toDateString()]);
    $new = BusinessClock::today()->addDays(9)->toDateString();

    $this->actingAs($this->admin)->put(route('work-orders.estimated-delivery', $order), ['estimated_delivery_on' => $new])->assertSessionHasNoErrors();

    expect($order->fresh()->estimated_delivery_on->toDateString())->toBe($new);

    $log = Activity::query()->where('event', 'estimated_delivery_changed')->firstOrFail();
    expect($log->log_name)->toBe('workshop')
        ->and($log->subject_id)->toBe($order->id)
        ->and($log->causer_id)->toBe($this->admin->id)
        ->and($log->properties['old']['estimated_delivery_on'])->toBe(BusinessClock::today()->addDays(2)->toDateString())
        ->and($log->properties['attributes']['estimated_delivery_on'])->toBe($new)
        // Only the explicit event: no extra generic "updated" entry for the same change.
        ->and(Activity::query()->where('subject_type', 'work_order')->where('event', 'updated')->count())->toBe(0);
});

test('la misma fecha no deja evento y una lista no admite cambiarla', function () {
    $date = BusinessClock::today()->addDays(2)->toDateString();
    $order = WorkOrder::factory()->inRepair()->create(['estimated_delivery_on' => $date]);

    $this->actingAs($this->admin)->put(route('work-orders.estimated-delivery', $order), ['estimated_delivery_on' => $date]);
    expect(Activity::query()->where('event', 'estimated_delivery_changed')->count())->toBe(0);

    $ready = WorkOrder::factory()->readyForPickup()->create();
    $this->putJson(route('work-orders.estimated-delivery', $ready), ['estimated_delivery_on' => $date])->assertStatus(409);
});

// ---------------------------------------------------------------------------
// Device password
// ---------------------------------------------------------------------------

test('ver la contraseña la devuelve por JSON sin caché y deja un evento sin el valor', function () {
    $order = WorkOrder::factory()->received()->withDevicePassword('pattern', '1-5-9-6')->create();

    $this->actingAs($this->admin)->postJson(route('work-orders.password.reveal', $order))
        ->assertOk()->assertExactJson(['type' => 'pattern', 'value' => '1-5-9-6'])
        ->assertHeader('Cache-Control', 'no-store, private');

    $log = Activity::query()->where('event', 'password_viewed')->firstOrFail();
    expect($log->log_name)->toBe('workshop')->and($log->causer_id)->toBe($this->admin->id)
        ->and(json_encode($log->properties))->not->toContain('1-5-9-6');
});

test('sin contraseña guardada o ya borrada, 404', function () {
    $none = WorkOrder::factory()->received()->create();
    $erased = WorkOrder::factory()->cancelled()->create();

    $this->actingAs($this->admin)->postJson(route('work-orders.password.reveal', $none))->assertNotFound();
    $this->postJson(route('work-orders.password.reveal', $erased))->assertNotFound();
    expect(Activity::query()->where('event', 'password_viewed')->count())->toBe(0);
});

test('ver la contraseña tiene límite de 10 por minuto', function () {
    $order = WorkOrder::factory()->received()->withDevicePassword()->create();

    foreach (range(1, 10) as $ignored) {
        $this->actingAs($this->admin)->postJson(route('work-orders.password.reveal', $order))->assertOk();
    }

    $this->postJson(route('work-orders.password.reveal', $order))->assertStatus(429);
});

// ---------------------------------------------------------------------------
// Internal notes
// ---------------------------------------------------------------------------

test('crea, edita y borra una nota propia, también en una OT entregada', function () {
    $order = WorkOrder::factory()->delivered()->create();
    $user = orderUser([PermissionName::WorkOrdersUpdate]);

    $this->actingAs($user)->post(route('work-orders.notes.store', $order), ['body' => 'Llamó el cliente'])->assertSessionHasNoErrors();

    $note = WorkOrderNote::query()->firstOrFail();
    expect($note->body)->toBe('Llamó el cliente')->and($note->work_order_id)->toBe($order->id)->and($note->created_by)->toBe($user->id);

    $this->put(route('work-orders.notes.update', [$order, $note]), ['body' => 'Llamó dos veces'])->assertSessionHasNoErrors();
    expect($note->fresh()->body)->toBe('Llamó dos veces');

    $this->delete(route('work-orders.notes.destroy', [$order, $note]))->assertSessionHasNoErrors();
    expect(WorkOrderNote::query()->count())->toBe(0)->and(WorkOrderNote::withTrashed()->count())->toBe(1);
});

test('las notas de otros solo las toca quien tiene notes_all', function () {
    $order = WorkOrder::factory()->received()->create();
    $note = WorkOrderNote::factory()->create(['work_order_id' => $order->id, 'created_by' => User::factory()->create()->id]);
    $editor = orderUser([PermissionName::WorkOrdersUpdate]);

    $this->actingAs($editor)->put(route('work-orders.notes.update', [$order, $note]), ['body' => 'Cambio'])->assertForbidden();
    $this->delete(route('work-orders.notes.destroy', [$order, $note]))->assertForbidden();
    expect($note->fresh()->body)->not->toBe('Cambio');

    $manager = orderUser([PermissionName::WorkOrdersUpdate, PermissionName::WorkOrdersNotesAll]);
    $this->actingAs($manager)->put(route('work-orders.notes.update', [$order, $note]), ['body' => 'Cambio'])->assertSessionHasNoErrors();
    $this->delete(route('work-orders.notes.destroy', [$order, $note]))->assertSessionHasNoErrors();
    expect(WorkOrderNote::query()->count())->toBe(0);
});

test('una nota de otra OT es 404 (no se puede tocar por la OT equivocada)', function () {
    $order = WorkOrder::factory()->received()->create();
    $other = WorkOrder::factory()->received()->create();
    $note = WorkOrderNote::factory()->create(['work_order_id' => $other->id, 'created_by' => $this->admin->id]);

    $this->actingAs($this->admin)->put(route('work-orders.notes.update', [$order, $note]), ['body' => 'x'])->assertNotFound();
    $this->delete(route('work-orders.notes.destroy', [$order, $note]))->assertNotFound();
    expect($note->fresh()->body)->not->toBe('x')->and(WorkOrderNote::query()->count())->toBe(1);
});

test('la nota exige texto', function () {
    $order = WorkOrder::factory()->received()->create();

    $this->actingAs($this->admin)->post(route('work-orders.notes.store', $order), ['body' => '   '])->assertSessionHasErrors('body');
});

test('una nota sin permiso de la ficha da 403 aunque sea la autora', function () {
    $order = WorkOrder::factory()->received()->create();
    $author = orderUser([], withView: false);
    $note = WorkOrderNote::factory()->create(['work_order_id' => $order->id, 'created_by' => $author->id]);

    $this->actingAs($author)->put(route('work-orders.notes.update', [$order, $note]), ['body' => 'x'])->assertForbidden();
});

// ---------------------------------------------------------------------------
// Card
// ---------------------------------------------------------------------------

test('la ficha trae lo necesario y nunca la contraseña, el código de retiro ni el token', function () {
    $order = WorkOrder::factory()->inDiagnosis()->withDevicePassword('pin', '7788')->withPickupCode('K7M4P2')->create();
    WorkOrderNote::factory()->create(['work_order_id' => $order->id, 'created_by' => $this->admin->id]);

    $response = $this->actingAs($this->admin)->get(route('work-orders.show', $order))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('work-orders/Show')
            ->where('work_order.code', $order->code)
            ->where('work_order.status', 'in_diagnosis')
            ->where('work_order.has_password', true)
            ->where('work_order.password_type', 'pin')
            ->missing('work_order.device_password')
            ->missing('work_order.pickup_code')
            ->missing('work_order.public_token')
            ->has('notes', 1)
            ->where('can.mark_ready', true)
            ->where('can.start_diagnosis', false)
            ->where('print', null));

    $html = $response->getContent();
    expect($html)->not->toContain('7788')->and($html)->not->toContain('K7M4P2')->and($html)->not->toContain($order->public_token_hash)
        // The token only travels inside the public link already built (one occurrence), never on its own.
        ->and(substr_count($html, $order->public_token))->toBe(1);
});

test('quien no puede ver la contraseña ve solo que existe', function () {
    $order = WorkOrder::factory()->received()->withDevicePassword()->create();
    $user = orderUser([PermissionName::WorkOrdersUpdate]);

    $this->actingAs($user)->get(route('work-orders.show', $order))
        ->assertInertia(fn (Assert $page) => $page->where('work_order.has_password', true)->where('can.view_password', false));
});

test('la ficha busca por número, no por id; un número inexistente es 404', function () {
    $order = WorkOrder::factory()->received()->create(['number' => 4242]);

    $this->actingAs($this->admin)->get('/work-orders/4242')->assertOk();
    $this->get('/work-orders/'.$order->id)->assertNotFound();
    $this->get('/work-orders/abc')->assertNotFound();
});

test('la ficha trae las OT anteriores del mismo equipo y la línea de tiempo', function () {
    $device = Device::factory()->create();
    $previous = WorkOrder::factory()->forDevice($device)->delivered()->create();
    $order = WorkOrder::factory()->forDevice($device)->received()->create();
    $this->actingAs($this->admin)->post(route('work-orders.start-diagnosis', $order));

    $this->get(route('work-orders.show', $order))->assertInertia(fn (Assert $page) => $page
        ->has('previous_orders', 1)
        ->where('previous_orders.0.code', $previous->code)
        ->has('timeline', 1)
        ->where('timeline.0.to', 'in_diagnosis'));
});

test('el historial muestra los cambios de la OT y de sus notas, solo con work_orders.history', function () {
    $order = WorkOrder::factory()->received()->create();
    $this->actingAs($this->admin)->put(route('work-orders.update', $order), ['problem_description' => 'Otra falla']);
    $this->post(route('work-orders.notes.store', $order), ['body' => 'Nota']);
    // Another order's activity must not show.
    WorkOrder::factory()->received()->create(['problem_description' => 'Ajena'])->update(['problem_description' => 'Ajena 2']);

    $this->get(route('work-orders.history', $order))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('work-orders/History')
        ->where('work_order.code', $order->code)
        ->has('activities.data', 3));

    $this->actingAs(orderUser([PermissionName::WorkOrdersUpdate]))->get(route('work-orders.history', $order))->assertForbidden();
});

test('la actividad general reconoce la OT y sus notas', function () {
    $order = WorkOrder::factory()->received()->create();
    $this->actingAs($this->admin)->post(route('work-orders.notes.store', $order), ['body' => 'Nota']);

    $this->get(route('activity.index', ['subject_type' => 'work_order_note']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('activities.data', 1));
    $this->get(route('activity.index', ['subject_type' => 'work_order']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('activities.data.0.subject.label', $order->code));
});
