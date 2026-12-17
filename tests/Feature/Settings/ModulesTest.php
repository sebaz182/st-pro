<?php

use App\Enums\Module;
use App\Enums\PermissionName;
use App\Models\BusinessProfile;
use App\Models\Setting;
use App\Models\User;
use App\Support\AppSettings;
use App\Support\Modules;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedPermissions();
    // The screen (resources/js/pages/settings/Modules.vue) is built by frontend-ux.
    config(['inertia.testing.ensure_pages_exist' => false]);
});

function modulesAdmin(): User
{
    return userWithPermissions([PermissionName::SettingsModules]);
}

test('Agenda viene prendida y el resto apagado y "próximamente"', function () {
    expect(Modules::enabled(Module::Agenda))->toBeTrue()
        ->and(Modules::enabled(Module::Stock))->toBeFalse()
        ->and(Modules::enabled(Module::Whatsapp))->toBeFalse()
        ->and(Modules::enabled(Module::OnlineBooking))->toBeFalse()
        ->and(Modules::activeKeys())->toBe(['agenda'])
        ->and(collect(Module::cases())->filter->isAvailable()->all())->toBe([Module::Agenda]);

    foreach (Module::cases() as $module) {
        expect($module->label())->not->toStartWith('modules.')
            ->and($module->description())->not->toStartWith('modules.');
    }
});

test('un módulo que no existe en esta versión no se prende aunque la fila diga true', function () {
    Setting::factory()->create(['key' => 'modules.stock', 'value' => true]);

    expect(Modules::enabled(Module::Stock))->toBeFalse();
});

test('el middleware module responde 404 con el módulo apagado y deja pasar con el prendido', function () {
    Route::middleware(['web', 'auth', 'module:agenda'])->get('/_test/agenda', fn () => 'agenda')->name('test.agenda');
    Route::middleware(['web', 'auth', 'module:inexistente'])->get('/_test/otro', fn () => 'otro')->name('test.otro');
    app('router')->getRoutes()->refreshNameLookups();

    $this->actingAs(User::factory()->create());

    $this->get('/_test/agenda')->assertOk()->assertSee('agenda');

    AppSettings::instance()->set('modules.agenda', false);

    $this->get('/_test/agenda')->assertNotFound();
    $this->get('/_test/otro')->assertNotFound();

    AppSettings::instance()->set('modules.agenda', true);

    $this->get('/_test/agenda')->assertOk();
});

test('la pantalla de módulos lista cada módulo con su estado y motivo', function () {
    $this->actingAs(modulesAdmin())
        ->get(route('modules.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Modules')
            ->has('modules', 4)
            ->where('modules.0.key', 'agenda')
            ->where('modules.0.label', 'Agenda')
            ->where('modules.0.enabled', true)
            ->where('modules.0.can_disable', true)
            ->where('modules.1.key', 'stock')
            ->where('modules.1.available', false)
            ->where('modules.1.can_enable', false)
            ->where('modules.1.blocked_reason', 'Próximamente')
            ->where('modules.3.dependencies.0.key', 'agenda'));
});

test('apagar y prender Agenda queda en el log settings y cambia la prop compartida modules', function () {
    $admin = modulesAdmin();
    $this->actingAs($admin);

    $this->put(route('modules.update', 'agenda'), ['enabled' => false])
        ->assertRedirect(route('modules.index'))
        ->assertSessionHas('success');

    expect(Modules::enabled(Module::Agenda))->toBeFalse();

    $this->get(route('modules.index'))->assertInertia(fn (Assert $page) => $page->where('modules.0.enabled', false)->where('modules', fn ($m) => true));
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('modules', []));

    $log = Activity::query()->where('log_name', 'settings')->where('subject_type', 'setting')->latest('id')->first();
    expect($log->causer_id)->toBe($admin->id)
        ->and($log->properties['attributes']['key'] ?? Setting::find($log->subject_id)->key)->toBe('modules.agenda');

    $this->put(route('modules.update', 'agenda'), ['enabled' => true])->assertSessionHas('success');

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('modules', ['agenda']));
});

test('apagar un módulo no borra ningún dato', function () {
    BusinessProfile::factory()->create(['name' => 'Taller Pérez']);
    Setting::factory()->create(['key' => 'numbering.quote_prefix', 'value' => 'PRES-']);
    $role = roleWithPermissions([PermissionName::SettingsAgenda]);
    $this->actingAs(modulesAdmin());

    $this->put(route('modules.update', 'agenda'), ['enabled' => false])->assertSessionHasNoErrors();

    expect(BusinessProfile::query()->count())->toBe(1)
        ->and(BusinessProfile::query()->first()->name)->toBe('Taller Pérez')
        ->and(AppSettings::instance()->get('numbering.quote_prefix'))->toBe('PRES-')
        ->and($role->fresh()->hasPermissionTo('settings.agenda'))->toBeTrue()
        ->and(Setting::query()->whereNotIn('key', ['modules.agenda'])->count())->toBe(1);
});

test('un módulo que todavía no existe no se puede prender', function (string $key) {
    $this->actingAs(modulesAdmin());

    $this->put(route('modules.update', $key), ['enabled' => true])->assertSessionHasErrors('module');

    expect(Setting::query()->where('key', "modules.{$key}")->exists())->toBeFalse();
})->with(['stock', 'whatsapp', 'online_booking']);

test('un módulo inexistente en la ruta da 404 y enabled es obligatorio', function () {
    $this->actingAs(modulesAdmin());

    $this->put('/settings/modules/nada', ['enabled' => true])->assertNotFound();
    $this->put(route('modules.update', 'agenda'), [])->assertSessionHasErrors('enabled');
});

describe('dependencias', function () {
    beforeEach(function () {
        // As if Reserva online were already released.
        config(['stpro.available_modules' => ['agenda', 'online_booking']]);
        $this->actingAs(modulesAdmin());
    });

    test('no se prende sin sus dependencias', function () {
        AppSettings::instance()->set('modules.agenda', false);

        $this->put(route('modules.update', 'online_booking'), ['enabled' => true])
            ->assertSessionHasErrors(['module' => 'Para prender Reserva online primero hay que prender: Agenda.']);

        expect(Modules::enabled(Module::OnlineBooking))->toBeFalse();
    });

    test('con la dependencia prendida se prende, y entonces no se puede apagar la Agenda', function () {
        $this->put(route('modules.update', 'online_booking'), ['enabled' => true])->assertSessionHasNoErrors();

        expect(Modules::enabled(Module::OnlineBooking))->toBeTrue();

        $this->put(route('modules.update', 'agenda'), ['enabled' => false])
            ->assertSessionHasErrors(['module' => 'No se puede apagar Agenda porque lo necesita: Reserva online.']);

        expect(Modules::enabled(Module::Agenda))->toBeTrue();

        $this->get(route('modules.index'))->assertInertia(fn (Assert $page) => $page
            ->where('modules.0.can_disable', false)
            ->where('modules.3.can_disable', true));

        $this->put(route('modules.update', 'online_booking'), ['enabled' => false])->assertSessionHasNoErrors();
        $this->put(route('modules.update', 'agenda'), ['enabled' => false])->assertSessionHasNoErrors();

        expect(Modules::enabled(Module::Agenda))->toBeFalse();
    });

    test('con la Agenda apagada por otra vía, Reserva online queda apagada aunque la fila diga true', function () {
        AppSettings::instance()->set('modules.online_booking', true);
        AppSettings::instance()->set('modules.agenda', false);

        expect(Modules::enabled(Module::OnlineBooking))->toBeFalse();
    });
});

describe('permisos de módulos apagados', function () {
    test('cada permiso sabe a qué módulo pertenece y settings.agenda es de agenda', function () {
        expect(PermissionName::SettingsAgenda->module())->toBe(Module::Agenda)
            ->and(PermissionName::SettingsBusiness->module())->toBeNull()
            ->and(Module::Agenda->permissions())->toBe([PermissionName::SettingsAgenda]);
    });

    test('la matriz de roles oculta los permisos del módulo apagado y los muestra al prenderlo', function () {
        $admin = userWithPermissions([PermissionName::RolesCreate, PermissionName::SettingsAgenda, PermissionName::SettingsModules]);
        $names = fn (Assert $page) => collect($page->toArray()['props']['permissions'])->pluck('permissions')->flatten(1)->pluck('name')->all();
        $this->actingAs($admin);

        $this->get(route('roles.create'))->assertInertia(function (Assert $page) use ($names) {
            expect($names($page))->toContain('settings.agenda', 'settings.business');
        });

        AppSettings::instance()->set('modules.agenda', false);

        $this->get(route('roles.create'))->assertInertia(function (Assert $page) use ($names) {
            expect($names($page))->not->toContain('settings.agenda')->toContain('settings.business');
        });
    });

    test('editar un rol con el módulo apagado conserva sus permisos de ese módulo', function () {
        $admin = userWithPermissions([PermissionName::RolesUpdate, PermissionName::SettingsAgenda, PermissionName::UsersView]);
        $role = roleWithPermissions([PermissionName::SettingsAgenda, PermissionName::UsersView]);
        AppSettings::instance()->set('modules.agenda', false);
        $this->actingAs($admin);

        $this->get(route('roles.edit', $role))->assertInertia(fn (Assert $page) => $page->where('role.permissions', ['users.view']));

        $this->put(route('roles.update', $role), ['name' => 'Soporte', 'permissions' => ['users.view']])->assertSessionHasNoErrors();

        expect($role->fresh()->getPermissionNames()->sort()->values()->all())->toBe(['settings.agenda', 'users.view']);

        AppSettings::instance()->set('modules.agenda', true);

        $this->get(route('roles.edit', $role))->assertInertia(fn (Assert $page) => $page->where('role.permissions', ['settings.agenda', 'users.view']));
    });
});
