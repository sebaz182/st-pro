<?php

use App\Enums\DefaultRole;
use App\Enums\Module;
use App\Enums\PermissionName;
use App\Models\BusinessProfile;
use App\Models\Role;
use App\Models\User;
use App\Notifications\EmailChangedNotification;
use App\Notifications\UserInvitationNotification;
use App\Support\AppSettings;
use App\Support\Markdown;
use Database\Seeders\DefaultRolesSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    seedPermissions();
});

function agendaOff(): void
{
    AppSettings::instance()->set('modules.agenda', false);
}

test('con Agenda apagada el Gate niega sus permisos aun al Administrador y el resto sigue igual', function () {
    $admin = User::factory()->admin()->create();
    $user = userWithPermissions([PermissionName::SettingsAgenda, PermissionName::SettingsBusiness]);

    expect($admin->can('settings.agenda'))->toBeTrue()->and($user->can('settings.agenda'))->toBeTrue();

    agendaOff();

    expect($admin->can('settings.agenda'))->toBeFalse()
        ->and($user->can('settings.agenda'))->toBeFalse()
        ->and($admin->can('settings.business'))->toBeTrue()
        ->and($user->can('settings.business'))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('algo.inexistente'))->toBeFalse();

    AppSettings::instance()->set('modules.agenda', true);
    expect($user->can('settings.agenda'))->toBeTrue();
});

test('auth.permissions no incluye los permisos de un módulo apagado', function () {
    $user = userWithPermissions([PermissionName::SettingsAgenda, PermissionName::SettingsBusiness]);

    $this->actingAs($user)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.permissions', ['settings.agenda', 'settings.business']));

    agendaOff();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.permissions', ['settings.business']));
});

test('no se puede agregar por PUT un permiso de un módulo apagado', function () {
    $admin = User::factory()->admin()->create();
    $role = roleWithPermissions([PermissionName::UsersView], 'Soporte');
    agendaOff();

    $this->actingAs($admin)
        ->put(route('roles.update', $role), ['name' => 'Soporte', 'permissions' => ['users.view', 'settings.agenda']])
        ->assertSessionHasErrors('permissions.1');

    expect($role->fresh()->hasPermissionTo('settings.agenda'))->toBeFalse();
});

test('toda ruta de un módulo exige el middleware module:<clave>', function () {
    // A fake route proves the check fails when the middleware is missing.
    Route::middleware(['web', 'auth'])->get('/_test/agenda-sin-modulo', fn () => 'x')->name('agenda.fake');

    $missing = routesMissingModuleMiddleware();

    expect($missing)->toBe(['agenda.fake' => 'agenda']);
});

test('las rutas reales de módulos tienen el middleware module:<clave>', function () {
    expect(routesMissingModuleMiddleware())->toBe([]);
});

/**
 * @return array<string, string> route name => module key missing its middleware
 */
function routesMissingModuleMiddleware(): array
{
    $missing = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        $name = (string) $route->getName();
        $middleware = $route->gatherMiddleware();
        $modules = [];

        // Permission-based: "can:<permission>" middleware of a module permission.
        foreach ($middleware as $item) {
            if (is_string($item) && str_starts_with($item, 'can:')) {
                $module = PermissionName::tryFrom(explode(',', substr($item, 4))[0])?->module();
                $module && $modules[] = $module->value;
            }
        }

        // Convention: "<module>.*" route names.
        foreach (Module::cases() as $module) {
            if (str_starts_with($name, $module->value.'.')) {
                $modules[] = $module->value;
            }
        }

        foreach (array_unique($modules) as $key) {
            if (! in_array("module:{$key}", $middleware, true)) {
                $missing[$name] = $key;
            }
        }
    }

    return $missing;
}

test('los throttles de vista previa y logo responden 429', function () {
    $user = userWithPermissions([PermissionName::SettingsBusiness]);
    $this->actingAs($user);

    foreach (range(1, 10) as $i) {
        $this->post(route('business.logo.store'), []);
    }
    $this->post(route('business.logo.store'), [])->assertStatus(429);

    foreach (range(1, 60) as $i) {
        $this->postJson(route('business.theme-preview'), []);
    }
    $this->postJson(route('business.theme-preview'), [])->assertStatus(429);
});

test('el negocio rechaza caracteres de control en nombre, razón social, calle y ciudad', function (string $field) {
    $this->actingAs(userWithPermissions([PermissionName::SettingsBusiness]));
    $base = ['name' => 'Taller', 'timezone' => 'UTC', 'currency_code' => 'ARS', 'currency_symbol' => '$'];

    $this->put(route('business.update'), [...$base, $field => "Uno\nDos"])->assertSessionHasErrors($field);
    $this->put(route('business.update'), [...$base, $field => "Uno\x07Dos"])->assertSessionHasErrors($field);
    $this->put(route('business.update'), [...$base, 'opening_hours_text' => "Lun a vie\nSáb", 'document_footer' => "a\nb"])->assertSessionHasNoErrors();
})->with(['name', 'legal_name', 'street', 'city']);

test('Markdown::escape neutraliza saltos de línea y sintaxis de bloque', function () {
    expect(Markdown::escape("Ana\n# Título"))->toBe('Ana \# Título')
        ->and(Markdown::escape('> cita'))->toBe('\> cita')
        ->and(Markdown::escape('- item'))->toBe('\- item')
        ->and(Markdown::escape('+ item'))->toBe('\+ item')
        ->and(Markdown::escape('1. item'))->toBe('1\. item')
        ->and(Markdown::escape("a\r\nb"))->toBe('a b')
        ->and(Markdown::escape(null))->toBe('');
});

test('un nombre con sintaxis de link no genera un link en los mails', function () {
    $user = User::factory()->create(['name' => '[Activá tu cuenta](https://phish.test)']);

    $invitation = (new UserInvitationNotification('token'))->toMail($user)->render();
    $changed = (new EmailChangedNotification($user->name, 'nuevo@example.com', now()->toImmutable()))->toMail($user)->render();

    foreach ([(string) $invitation, (string) $changed] as $html) {
        expect($html)->not->toContain('href="https://phish.test"');
    }
});

test('logo_path y logo_raster_path no son asignables en masa', function () {
    $profile = (new BusinessProfile)->fill(['name' => 'X', 'logo_path' => 'x', 'logo_raster_path' => 'y']);

    expect($profile->logo_path)->toBeNull()->and($profile->logo_raster_path)->toBeNull()->and($profile->name)->toBe('X');
});

test('las claves extra del tema no se guardan ni salen en el HTML', function () {
    $this->actingAs(userWithPermissions([PermissionName::SettingsBusiness]));
    $theme = ['base' => 'light', 'primary' => '#1d4ed8', 'secondary' => '#e0e7ff', 'background' => '#f8fafc', 'card' => '#ffffff', 'sidebar' => '#0f172a', 'sidebar_active' => '#1e3a8a', 'evil' => '</style><script>alert(1)</script>'];

    $this->put(route('business.update'), ['name' => 'Taller', 'timezone' => 'UTC', 'currency_code' => 'ARS', 'currency_symbol' => '$', 'theme_enabled' => true, 'theme' => $theme])
        ->assertSessionHasNoErrors();

    expect(BusinessProfile::query()->sole()->theme)->not->toHaveKey('evil');
    $this->get(route('dashboard'))->assertOk()->assertDontSee('alert(1)', false);
});

test('un visitante sin sesión que dispara un chequeo de Gate recibe false sin excepción', function () {
    expect(Gate::forUser(null)->allows('users.view'))->toBeFalse()
        ->and(Gate::forUser(null)->allows('settings.agenda'))->toBeFalse()
        ->and(Gate::forUser(null)->denies('algo.inexistente'))->toBeTrue();
});

test('el Gate propio respeta el permiso: con permiso pasa y sin permiso no', function () {
    $with = userWithPermissions([PermissionName::UsersView]);
    $without = User::factory()->create();

    expect($with->can('users.view'))->toBeTrue()
        ->and($without->can('users.view'))->toBeFalse();

    $this->actingAs($with)->get(route('users.index'))->assertOk();
    $this->actingAs($without)->get(route('users.index'))->assertForbidden();
});

test('las Policies con lógica propia siguen funcionando con el Gate propio', function () {
    $admin = User::factory()->admin()->create();
    $other = userWithPermissions([PermissionName::UsersView]);
    $system = Role::query()->where('is_system', true)->firstOrFail();

    expect($admin->can('deactivate', $admin))->toBeFalse()
        ->and($admin->can('deactivate', $other))->toBeTrue()
        ->and($admin->can('update', $system))->toBeFalse()
        ->and($admin->can('delete', $system))->toBeFalse();
});

test('el rol Administrador tiene todos los permisos tras correr PermissionSeeder', function () {
    $this->seed(DefaultRolesSeeder::class);
    $this->seed(PermissionSeeder::class);

    $admin = Role::findByKey(DefaultRole::Admin);

    expect($admin->permissions()->count())->toBe(count(PermissionName::cases()));
});
