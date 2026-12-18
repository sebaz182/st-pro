<?php

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create(['name' => 'Admin']);
    // Start every test from an empty log (factories log "created").
    Activity::query()->delete();
});

/**
 * Ids of the listed activities, in order.
 *
 * @param  array<string, mixed>  $query
 * @return list<int>
 */
function listedActivityIds(array $query = []): array
{
    $ids = [];

    test()->actingAs(test()->admin)
        ->get(route('activity.index', $query))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$ids) {
            $ids = collect($page->toArray()['props']['activities']['data'])->pluck('id')->all();
        });

    return $ids;
}

test('muestra cada entrada lista para leer: descripción, causante, entidad y cambios', function () {
    $beto = User::factory()->create(['name' => 'Beto']);
    $this->actingAs($this->admin)->post(route('users.deactivate', $beto));

    $this->actingAs($this->admin)
        ->get(route('activity.index', ['event' => 'deactivated', 'subject_type' => 'user']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('activity/Index')
            ->has('activities.data', 1)
            ->where('activities.data.0.log', 'security')
            ->where('activities.data.0.log_label', 'Seguridad')
            ->where('activities.data.0.event', 'deactivated')
            ->where('activities.data.0.description', 'Usuario desactivado')
            ->where('activities.data.0.causer', ['id' => $this->admin->id, 'name' => 'Admin'])
            ->where('activities.data.0.subject.type', 'user')
            ->where('activities.data.0.subject.type_label', 'Usuario')
            ->where('activities.data.0.subject.id', $beto->id)
            ->where('activities.data.0.subject.label', 'Beto')
            ->where('activities.data.0.subject.exists', true)
            ->where('activities.data.0.changes.0.field', 'deactivated_at')
            ->where('activities.data.0.changes.0.label', 'Desactivado el')
            ->where('activities.data.0.changes.0.old', null)
            ->etc());
});

test('ofrece las opciones de los filtros', function () {
    $this->actingAs($this->admin)->post(route('users.deactivate', User::factory()->create()));

    $this->actingAs($this->admin)
        ->get(route('activity.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('causers', [['id' => $this->admin->id, 'name' => 'Admin']])
            ->where('subject_types', [
                ['value' => 'user', 'label' => 'Usuario'],
                ['value' => 'role', 'label' => 'Rol'],
                ['value' => 'business_profile', 'label' => 'Datos del negocio'],
                ['value' => 'setting', 'label' => 'Parámetro'],
                ['value' => 'client', 'label' => 'Cliente'],
                ['value' => 'device_type', 'label' => 'Tipo de equipo'],
                ['value' => 'device_brand', 'label' => 'Marca'],
                ['value' => 'device_model', 'label' => 'Modelo'],
                ['value' => 'device', 'label' => 'Equipo'],
                ['value' => 'common_fault', 'label' => 'Falla frecuente'],
                ['value' => 'work_order', 'label' => 'Orden de trabajo'],
                ['value' => 'work_order_note', 'label' => 'Nota de orden de trabajo'],
                ['value' => 'quote', 'label' => 'Presupuesto'],
            ])
            ->has('events', count(ActivityEvent::cases()))
            ->where('logs', [
                ['value' => 'security', 'label' => 'Seguridad'],
                ['value' => 'auth', 'label' => 'Autenticación'],
                ['value' => 'settings', 'label' => 'Configuración'],
                ['value' => 'clients', 'label' => 'Clientes'],
                ['value' => 'workshop', 'label' => 'Taller'],
            ])
            ->where('filters', ['log' => null, 'causer' => null, 'subject_type' => null, 'event' => null, 'from' => null, 'to' => null]));
});

test('muestra el contexto de los eventos de autenticación', function () {
    $this->withHeader('User-Agent', 'Navegador de prueba')
        ->post(route('login'), ['email' => 'nadie@example.com', 'password' => 'wrong-password']);

    $this->actingAs($this->admin)
        ->get(route('activity.index', ['event' => 'login_failed']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('activities.data.0.subject', null)
            ->where('activities.data.0.causer', null)
            ->where('activities.data.0.context', [
                ['key' => 'ip', 'label' => 'Dirección IP', 'value' => '127.0.0.1'],
                ['key' => 'user_agent', 'label' => 'Navegador', 'value' => 'Navegador de prueba'],
                ['key' => 'email', 'label' => 'Correo intentado', 'value' => 'nadie@example.com'],
            ])
            ->etc());
});

test('si la entidad fue eliminada muestra el nombre registrado', function () {
    $pending = User::factory()->pending()->create(['name' => 'Ana Borrada']);
    $this->actingAs($this->admin)->delete(route('users.destroy', $pending));

    $this->actingAs($this->admin)
        ->get(route('activity.index', ['event' => 'deleted']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('activities.data.0.subject.label', 'Ana Borrada')
            ->where('activities.data.0.subject.exists', false)
            ->etc());
});

test('pagina de a 25, de la más reciente a la más antigua', function () {
    foreach (range(1, 30) as $i) {
        activity('security')->event('updated')->log("entrada {$i}");
    }
    $ids = Activity::query()->orderByDesc('id')->pluck('id')->all();

    expect(listedActivityIds())->toBe(array_slice($ids, 0, 25))
        ->and(listedActivityIds(['page' => 2]))->toBe(array_slice($ids, 25));

    $this->actingAs($this->admin)
        ->get(route('activity.index', ['event' => 'updated']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('activities.total', 30)
            ->where('activities.per_page', 25)
            ->where('activities.next_page_url', fn (string $url) => str_contains($url, 'event=updated')));
});

test('filtra por registro, causante, tipo de entidad y evento', function () {
    $other = User::factory()->create();
    $role = roleWithPermissions([]);
    Activity::query()->delete();
    $login = activity('auth')->event('login')->causedBy($this->admin)->performedOn($this->admin)->log('login');
    $byAdmin = activity('security')->event('deactivated')->causedBy($this->admin)->performedOn($other)->log('deactivated');
    $byOther = activity('security')->event('permissions_changed')->causedBy($other)->performedOn($role)->log('permissions_changed');

    expect(listedActivityIds(['log' => 'auth']))->toBe([$login->id])
        ->and(listedActivityIds(['causer' => $other->id]))->toBe([$byOther->id])
        ->and(listedActivityIds(['causer' => $this->admin->id, 'log' => 'security']))->toBe([$byAdmin->id])
        ->and(listedActivityIds(['subject_type' => 'role']))->toBe([$byOther->id])
        ->and(listedActivityIds(['subject_type' => 'user', 'event' => 'login']))->toBe([$login->id])
        ->and(listedActivityIds(['event' => 'deactivated']))->toBe([$byAdmin->id]);
});

test('filtra por rango de fechas, con días completos', function () {
    $old = activity('security')->createdAt(now()->setDate(2026, 1, 10)->setTime(23, 59))->log('vieja');
    $middle = activity('security')->createdAt(now()->setDate(2026, 1, 15)->setTime(0, 0))->log('del medio');
    $recent = activity('security')->createdAt(now()->setDate(2026, 1, 20)->setTime(12, 0))->log('reciente');

    expect(listedActivityIds(['from' => '2026-01-15']))->toBe([$recent->id, $middle->id])
        ->and(listedActivityIds(['to' => '2026-01-10']))->toBe([$old->id])
        ->and(listedActivityIds(['from' => '2026-01-11', 'to' => '2026-01-19']))->toBe([$middle->id]);
});

test('ignora filtros inválidos', function () {
    activity('security')->log('una');

    $this->actingAs($this->admin)
        ->get(route('activity.index', [
            'log' => 'bogus',
            'causer' => 'abc',
            'subject_type' => 'App\\Models\\User',
            'event' => 'drop table',
            'from' => '2026-13-45',
            'to' => 'ayer',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters', ['log' => null, 'causer' => null, 'subject_type' => null, 'event' => null, 'from' => null, 'to' => null])
            ->has('activities.data', 1));
});

test('sin activity.view da 403', function () {
    $this->actingAs(userWithAllPermissionsExcept(PermissionName::ActivityView))
        ->get(route('activity.index', ['log' => 'auth']))
        ->assertForbidden();
});
