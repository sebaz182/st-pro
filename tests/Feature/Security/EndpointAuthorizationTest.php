<?php

/*
 * Authorization matrix of every endpoint of the security module
 * (docs/modulos/seguridad.md, section 5). Each row is the permission the
 * endpoint requires and a closure that sends the request; targets are
 * created inside the closure so each case is independent.
 *
 * The happy path of each endpoint is in the test file of its topic.
 */

use App\Enums\DefaultRole;
use App\Enums\PermissionName;
use App\Models\BusinessProfile;
use App\Models\Client;
use App\Models\CommonFault;
use App\Models\Device;
use App\Models\DeviceBrand;
use App\Models\DeviceModel;
use App\Models\DeviceType;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

require_once __DIR__.'/../Devices/Support.php';

dataset('security endpoints', [
    'users.index' => [PermissionName::UsersView, fn (TestCase $t): TestResponse => $t->get(route('users.index'))],
    'users.create' => [PermissionName::UsersCreate, fn (TestCase $t): TestResponse => $t->get(route('users.create'))],
    'users.store' => [PermissionName::UsersCreate, fn (TestCase $t): TestResponse => $t->post(route('users.store'), [
        'name' => 'Nuevo', 'email' => 'nuevo@example.com',
    ])],
    'users.store con roles' => [PermissionName::RolesAssign, fn (TestCase $t): TestResponse => $t->post(route('users.store'), [
        'name' => 'Nuevo', 'email' => 'nuevo@example.com', 'roles' => [],
    ])],
    'users.edit' => [PermissionName::UsersUpdate, fn (TestCase $t): TestResponse => $t->get(route('users.edit', User::factory()->create()))],
    'users.update' => [PermissionName::UsersUpdate, function (TestCase $t): TestResponse {
        $user = User::factory()->create();

        return $t->put(route('users.update', $user), ['name' => 'Otro', 'email' => $user->email]);
    }],
    'users.update con roles' => [PermissionName::RolesAssign, function (TestCase $t): TestResponse {
        $user = User::factory()->create();

        return $t->put(route('users.update', $user), ['name' => 'Otro', 'email' => $user->email, 'roles' => []]);
    }],
    'users.deactivate' => [PermissionName::UsersDeactivate, fn (TestCase $t): TestResponse => $t->post(route('users.deactivate', User::factory()->create()))],
    'users.activate' => [PermissionName::UsersDeactivate, fn (TestCase $t): TestResponse => $t->post(route('users.activate', User::factory()->inactive()->create()))],
    'users.invitation.resend' => [PermissionName::UsersCreate, fn (TestCase $t): TestResponse => $t->post(route('users.invitation.resend', User::factory()->pending()->create()))],
    'users.password-reset.send' => [PermissionName::UsersUpdate, fn (TestCase $t): TestResponse => $t->post(route('users.password-reset.send', User::factory()->create()))],
    'users.destroy' => [PermissionName::UsersDelete, fn (TestCase $t): TestResponse => $t->delete(route('users.destroy', User::factory()->pending()->create()))],
    'roles.index' => [PermissionName::RolesView, fn (TestCase $t): TestResponse => $t->get(route('roles.index'))],
    'roles.create' => [PermissionName::RolesCreate, fn (TestCase $t): TestResponse => $t->get(route('roles.create'))],
    'roles.store' => [PermissionName::RolesCreate, fn (TestCase $t): TestResponse => $t->post(route('roles.store'), [
        'name' => 'Soporte', 'permissions' => [],
    ])],
    'roles.edit' => [PermissionName::RolesUpdate, fn (TestCase $t): TestResponse => $t->get(route('roles.edit', roleWithPermissions([])))],
    'roles.update' => [PermissionName::RolesUpdate, fn (TestCase $t): TestResponse => $t->put(route('roles.update', roleWithPermissions([])), [
        'name' => 'Renombrado', 'permissions' => [],
    ])],
    'roles.destroy' => [PermissionName::RolesDelete, fn (TestCase $t): TestResponse => $t->delete(route('roles.destroy', roleWithPermissions([])))],
    'activity.index' => [PermissionName::ActivityView, fn (TestCase $t): TestResponse => $t->get(route('activity.index'))],
    'business.edit' => [PermissionName::SettingsBusiness, fn (TestCase $t): TestResponse => $t->get(route('business.edit'))],
    'business.update' => [PermissionName::SettingsBusiness, fn (TestCase $t): TestResponse => $t->put(route('business.update'), [
        'name' => 'Taller', 'timezone' => 'America/Argentina/Buenos_Aires', 'currency_code' => 'ARS', 'currency_symbol' => '$',
    ])],
    'business.theme-preview' => [PermissionName::SettingsBusiness, fn (TestCase $t): TestResponse => $t->post(route('business.theme-preview'), [
        'brand_color' => '#1d4ed8',
    ])],
    'business.logo.store' => [PermissionName::SettingsBusiness, fn (TestCase $t): TestResponse => $t->post(route('business.logo.store'), [
        'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
    ])],
    'business.logo.destroy' => [PermissionName::SettingsBusiness, fn (TestCase $t): TestResponse => $t->delete(route('business.logo.destroy'))],
    'modules.index' => [PermissionName::SettingsModules, fn (TestCase $t): TestResponse => $t->get(route('modules.index'))],
    'modules.update' => [PermissionName::SettingsModules, fn (TestCase $t): TestResponse => $t->put(route('modules.update', 'agenda'), ['enabled' => false])],
    'clients.index' => [PermissionName::ClientsView, fn (TestCase $t): TestResponse => $t->get(route('clients.index'))],
    'clients.create' => [PermissionName::ClientsCreate, fn (TestCase $t): TestResponse => $t->get(route('clients.create'))],
    'clients.store' => [PermissionName::ClientsCreate, fn (TestCase $t): TestResponse => $t->post(route('clients.store'), ['name' => 'Nuevo', 'email' => 'nuevo@example.com'])],
    'clients.quick-store' => [PermissionName::ClientsCreate, fn (TestCase $t): TestResponse => $t->post(route('clients.quick-store'), ['name' => 'Nuevo', 'email' => 'nuevo@example.com'])],
    'clients.show' => [PermissionName::ClientsView, fn (TestCase $t): TestResponse => $t->get(route('clients.show', Client::factory()->create()))],
    'clients.edit' => [PermissionName::ClientsUpdate, fn (TestCase $t): TestResponse => $t->get(route('clients.edit', Client::factory()->create()))],
    'clients.update' => [PermissionName::ClientsUpdate, fn (TestCase $t): TestResponse => $t->put(route('clients.update', Client::factory()->create()), ['name' => 'Otro', 'email' => 'otro@example.com'])],
    'clients.destroy' => [PermissionName::ClientsDelete, fn (TestCase $t): TestResponse => $t->delete(route('clients.destroy', Client::factory()->create()))],
    'clients.history' => [PermissionName::ClientsHistory, fn (TestCase $t): TestResponse => $t->get(route('clients.history', Client::factory()->create()))],
    'devices.index' => [PermissionName::WorkOrdersView, fn (TestCase $t): TestResponse => $t->get(route('devices.index'))],
    'devices.show' => [PermissionName::WorkOrdersView, fn (TestCase $t): TestResponse => $t->get(route('devices.show', Device::factory()->create()))],
    'clients.devices.create' => [PermissionName::WorkOrdersCreate, fn (TestCase $t): TestResponse => $t->get(route('clients.devices.create', Client::factory()->create()))],
    'clients.devices.store' => [PermissionName::WorkOrdersCreate, fn (TestCase $t): TestResponse => $t->post(route('clients.devices.store', Client::factory()->create()), devicePayload())],
    'devices.edit' => [PermissionName::WorkOrdersUpdate, fn (TestCase $t): TestResponse => $t->get(route('devices.edit', Device::factory()->create()))],
    'devices.update' => [PermissionName::WorkOrdersUpdate, fn (TestCase $t): TestResponse => $t->put(route('devices.update', Device::factory()->create()), devicePayload())],
    'catalog.types.index' => [PermissionName::SettingsWorkshop, fn (TestCase $t): TestResponse => $t->get(route('catalog.types.index'))],
    'catalog.types.store' => [PermissionName::SettingsWorkshop, fn (TestCase $t): TestResponse => $t->post(route('catalog.types.store'), ['name' => 'Nuevo tipo'])],
    'catalog.types.update' => [PermissionName::SettingsWorkshop, fn (TestCase $t): TestResponse => $t->put(route('catalog.types.update', DeviceType::factory()->create()), ['name' => 'Otro tipo'])],
    'catalog.types.toggle' => [PermissionName::SettingsWorkshop, fn (TestCase $t): TestResponse => $t->patch(route('catalog.types.toggle', DeviceType::factory()->create()), ['is_active' => false])],
    'catalog.types.destroy' => [PermissionName::SettingsWorkshop, fn (TestCase $t): TestResponse => $t->delete(route('catalog.types.destroy', DeviceType::factory()->create()))],
    'catalog.brands.index' => [PermissionName::SettingsWorkshop, fn (TestCase $t): TestResponse => $t->get(route('catalog.brands.index'))],
    'catalog.brands.store' => [PermissionName::SettingsWorkshop, fn (TestCase $t): TestResponse => $t->post(route('catalog.brands.store'), ['name' => 'Marca nueva'])],
    'catalog.brands.update' => [PermissionName::SettingsWorkshop, fn (TestCase $t): TestResponse => $t->put(route('catalog.brands.update', DeviceBrand::factory()->create()), ['name' => 'Otra marca'])],
    'catalog.brands.toggle' => [PermissionName::SettingsWorkshop, fn (TestCase $t): TestResponse => $t->patch(route('catalog.brands.toggle', DeviceBrand::factory()->create()), ['is_active' => false])],
    'catalog.brands.destroy' => [PermissionName::SettingsWorkshop, fn (TestCase $t): TestResponse => $t->delete(route('catalog.brands.destroy', DeviceBrand::factory()->create()))],
    'catalog.models.index' => [PermissionName::SettingsWorkshop, fn (TestCase $t): TestResponse => $t->get(route('catalog.models.index'))],
    'catalog.models.store' => [PermissionName::SettingsWorkshop, fn (TestCase $t): TestResponse => $t->post(route('catalog.models.store'), ['device_brand_id' => DeviceBrand::factory()->create()->id, 'device_type_id' => DeviceType::factory()->create()->id, 'name' => 'Modelo'])],
    'catalog.models.update' => [PermissionName::SettingsWorkshop, function (TestCase $t): TestResponse {
        $model = DeviceModel::factory()->create();

        return $t->put(route('catalog.models.update', $model), ['device_brand_id' => $model->device_brand_id, 'device_type_id' => $model->device_type_id, 'name' => 'Otro']);
    }],
    'catalog.models.toggle' => [PermissionName::SettingsWorkshop, fn (TestCase $t): TestResponse => $t->patch(route('catalog.models.toggle', DeviceModel::factory()->create()), ['is_active' => false])],
    'catalog.models.destroy' => [PermissionName::SettingsWorkshop, fn (TestCase $t): TestResponse => $t->delete(route('catalog.models.destroy', DeviceModel::factory()->create()))],
    'catalog.faults.index' => [PermissionName::SettingsWorkshop, fn (TestCase $t): TestResponse => $t->get(route('catalog.faults.index'))],
    'catalog.faults.store' => [PermissionName::SettingsWorkshop, fn (TestCase $t): TestResponse => $t->post(route('catalog.faults.store'), ['name' => 'No enciende'])],
    'catalog.faults.update' => [PermissionName::SettingsWorkshop, fn (TestCase $t): TestResponse => $t->put(route('catalog.faults.update', CommonFault::factory()->create()), ['name' => 'Otra falla'])],
    'catalog.faults.toggle' => [PermissionName::SettingsWorkshop, fn (TestCase $t): TestResponse => $t->patch(route('catalog.faults.toggle', CommonFault::factory()->create()), ['is_active' => false])],
    'catalog.faults.destroy' => [PermissionName::SettingsWorkshop, fn (TestCase $t): TestResponse => $t->delete(route('catalog.faults.destroy', CommonFault::factory()->create()))],
]);

beforeEach(function () {
    seedPermissions();
    Storage::fake('local');
});

test('un invitado es redirigido al login', function (PermissionName $permission, Closure $send) {
    $send($this)->assertRedirect(route('login'));

    $this->assertGuest();
})->with('security endpoints');

test('un usuario sin permisos recibe 403', function (PermissionName $permission, Closure $send) {
    $this->actingAs(User::factory()->create());

    $send($this)->assertForbidden();
})->with('security endpoints');

test('un usuario con todos los permisos salvo el requerido recibe 403', function (PermissionName $permission, Closure $send) {
    $this->actingAs(userWithAllPermissionsExcept($permission));

    $send($this)->assertForbidden();
})->with('security endpoints');

test('un usuario desactivado con la sesión abierta es expulsado de cualquier endpoint', function (PermissionName $permission, Closure $send) {
    $admin = User::factory()->admin()->create();
    $admin->forceFill(['deactivated_at' => now()])->save();
    $this->actingAs($admin);

    $send($this)->assertRedirect(route('login'));

    $this->assertGuest();
})->with('security endpoints');

test('una respuesta 403 no modifica nada', function () {
    $this->actingAs(userWithAllPermissionsExcept(PermissionName::UsersCreate, PermissionName::RolesCreate, PermissionName::UsersDelete, PermissionName::RolesDelete));
    $pending = User::factory()->pending()->create();
    $role = roleWithPermissions([]);
    $activities = Activity::query()->count();
    $roles = Role::query()->count();

    $this->post(route('users.store'), ['name' => 'Nuevo', 'email' => 'nuevo@example.com'])->assertForbidden();
    $this->post(route('roles.store'), ['name' => 'Soporte', 'permissions' => []])->assertForbidden();
    $this->delete(route('users.destroy', $pending))->assertForbidden();
    $this->delete(route('roles.destroy', $role))->assertForbidden();

    $this->assertDatabaseMissing('users', ['email' => 'nuevo@example.com']);
    $this->assertDatabaseMissing('roles', ['name' => 'Soporte']);
    $this->assertModelExists($pending);
    $this->assertModelExists($role);
    expect(Activity::query()->count())->toBe($activities)
        ->and(Role::query()->count())->toBe($roles);
});

test('un 403 de Configuración no guarda nada: ni negocio, ni logo, ni parámetros ni log', function () {
    $this->actingAs(userWithAllPermissionsExcept(PermissionName::SettingsBusiness, PermissionName::SettingsModules));
    $activities = Activity::query()->count();

    $this->put(route('business.update'), ['name' => 'Taller', 'timezone' => 'UTC', 'currency_code' => 'ARS', 'currency_symbol' => '$'])->assertForbidden();
    $this->post(route('business.logo.store'), ['logo' => UploadedFile::fake()->image('logo.png', 200, 200)])->assertForbidden();
    $this->put(route('modules.update', 'agenda'), ['enabled' => false])->assertForbidden();

    expect(BusinessProfile::query()->count())->toBe(0)
        ->and(Setting::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([])
        ->and(Activity::query()->count())->toBe($activities);
});

test('Recepción y Técnico no tienen permisos de Configuración por defecto', function () {
    foreach (PermissionName::cases() as $permission) {
        if (str_starts_with($permission->value, 'settings.')) {
            expect($permission->defaultRoles())->toBe([DefaultRole::Admin]);
        }
    }

    expect(Role::query()->admin()->first()->hasPermissionTo('settings.modules'))->toBeTrue();
});

test('una respuesta 403 de Clientes no crea, modifica ni borra nada', function () {
    $client = Client::factory()->create(['name' => 'Intacto']);
    $this->actingAs(userWithAllPermissionsExcept(PermissionName::ClientsCreate, PermissionName::ClientsUpdate, PermissionName::ClientsDelete));

    $this->post(route('clients.store'), ['name' => 'Nuevo', 'email' => 'nuevo@example.com'])->assertForbidden();
    $this->put(route('clients.update', $client), ['name' => 'Cambiado', 'email' => 'x@example.com'])->assertForbidden();
    $this->delete(route('clients.destroy', $client))->assertForbidden();

    expect(Client::query()->count())->toBe(1)
        ->and($client->fresh()->name)->toBe('Intacto');
});

test('las preferencias propias de apariencia piden sesión pero no permisos', function () {
    $this->get(route('appearance'))->assertRedirect(route('login'));
    $this->put(route('appearance.update'), ['theme' => 'dark'])->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create());

    $this->get(route('appearance'))->assertOk();
    $this->put(route('appearance.update'), ['theme' => 'dark'])->assertSessionHasNoErrors();
});

test('el logo del negocio es público y el resto de /settings/business no', function () {
    $this->get(route('brand.logo', ['file' => str_repeat('a', 40).'.png']))->assertNotFound();
    $this->get('/settings/business')->assertRedirect(route('login'));
});

test('las opciones del catálogo y el alta al vuelo piden alguno de sus permisos: sin sesión 401 y sin ninguno 403', function () {
    $this->getJson(route('catalog.options'))->assertUnauthorized();
    $this->postJson(route('catalog.brands.quick'), ['name' => 'Marca'])->assertUnauthorized();
    $this->postJson(route('catalog.models.quick'), ['name' => 'Modelo'])->assertUnauthorized();
    $this->get(route('catalog.options'))->assertRedirect(route('login'));

    $this->actingAs(userWithAllPermissionsExcept(PermissionName::WorkOrdersCreate, PermissionName::WorkOrdersUpdate, PermissionName::SettingsWorkshop));
    $this->getJson(route('catalog.options'))->assertForbidden();

    $this->actingAs(userWithAllPermissionsExcept(PermissionName::WorkOrdersCreate, PermissionName::SettingsWorkshop));
    $this->postJson(route('catalog.brands.quick'), ['name' => 'Marca'])->assertForbidden();
    $this->postJson(route('catalog.models.quick'), [
        'name' => 'Modelo', 'device_brand_id' => DeviceBrand::factory()->create()->id, 'device_type_id' => DeviceType::factory()->create()->id,
    ])->assertForbidden();
});

test('un 403 del catálogo no crea, modifica ni borra nada', function () {
    $type = DeviceType::factory()->create(['name' => 'Intacto']);
    $this->actingAs(userWithAllPermissionsExcept(PermissionName::SettingsWorkshop));
    $types = DeviceType::query()->count();

    $this->post(route('catalog.types.store'), ['name' => 'Nuevo'])->assertForbidden();
    $this->put(route('catalog.types.update', $type), ['name' => 'Cambiado'])->assertForbidden();
    $this->delete(route('catalog.types.destroy', $type))->assertForbidden();

    expect(DeviceType::query()->count())->toBe($types)->and($type->fresh()->name)->toBe('Intacto');
});
