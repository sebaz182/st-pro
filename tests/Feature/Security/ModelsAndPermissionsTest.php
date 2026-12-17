<?php

/*
 * Permission list and translations, mass assignment protection and the
 * User model rules (status scopes, email normalization, audit columns).
 */

use App\Enums\ActivityEvent;
use App\Enums\ActivityLog;
use App\Enums\PermissionName;
use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Lang;

describe('catálogo de permisos y textos', function () {
    test('la aplicación está en español', function () {
        expect(app()->getLocale())->toBe('es');
    });

    test('cada permiso tiene su etiqueta en español y no una clave cruda', function (PermissionName $permission) {
        expect(Lang::has('permissions.'.$permission->value, 'es', false))->toBeTrue()
            ->and($permission->label())->not->toBe('permissions.'.$permission->value)
            ->and($permission->label())->not->toBe($permission->value)
            ->and($permission->label())->not->toBeEmpty();
    })->with(PermissionName::cases());

    test('lang/es/permissions.php no tiene etiquetas de permisos que no existen', function () {
        $keys = array_keys(require lang_path('es/permissions.php'));

        expect(collect($keys)->sort()->values()->all())->toBe(collect(PermissionName::values())->sort()->values()->all());
    });

    test('cada grupo de permisos tiene su etiqueta', function () {
        $groups = collect(PermissionName::values())->map(fn (string $name) => strtok($name, '.'))->unique();

        foreach ($groups as $group) {
            expect(Lang::has("roles.groups.{$group}", 'es', false))->toBeTrue("Falta roles.groups.{$group}");
        }
    });

    test('cada evento, registro y estado tiene su etiqueta en español', function () {
        foreach (ActivityEvent::cases() as $event) {
            expect(Lang::has('activity.events.'.$event->value, 'es', false))->toBeTrue("Falta activity.events.{$event->value}");
        }
        foreach (ActivityLog::cases() as $log) {
            expect(Lang::has('activity.logs.'.$log->value, 'es', false))->toBeTrue("Falta activity.logs.{$log->value}");
        }
        foreach (UserStatus::cases() as $status) {
            expect(Lang::has('users.status.'.$status->value, 'es', false))->toBeTrue("Falta users.status.{$status->value}");
        }
    });

    test('los permisos siguen el formato recurso.acción', function (PermissionName $permission) {
        expect($permission->value)->toMatch('/^[a-z_]+\.[a-z_-]+$/');
    })->with(PermissionName::cases());
});

describe('asignación masiva', function () {
    test('is_system de un rol no se asigna en masa', function () {
        $role = Role::create(['name' => 'Soporte', 'guard_name' => 'web', 'is_system' => true]);
        expect($role->fresh()->is_system)->toBeFalse();

        $role->fill(['is_system' => true])->save();
        expect($role->fresh()->is_system)->toBeFalse();
    });

    test('del usuario solo se asignan en masa el nombre y el email', function () {
        $creator = User::factory()->create();

        $user = User::create([
            'name' => 'Ana',
            'email' => 'ana@example.com',
            'password' => 'password',
            'remember_token' => 'token',
            'email_verified_at' => now(),
            'deactivated_at' => now(),
            'last_login_at' => now(),
            'created_by' => $creator->id,
            'updated_by' => $creator->id,
        ])->fresh();

        expect($user->name)->toBe('Ana')
            ->and($user->email)->toBe('ana@example.com')
            ->and($user->password)->toBeNull()
            ->and($user->remember_token)->toBeNull()
            ->and($user->email_verified_at)->toBeNull()
            ->and($user->deactivated_at)->toBeNull()
            ->and($user->last_login_at)->toBeNull()
            ->and($user->created_by)->toBeNull()
            ->and($user->updated_by)->toBeNull();
    });
});

describe('modelo User', function () {
    test('guarda el email en minúsculas y sin espacios', function () {
        $user = User::factory()->create(['email' => '  Ana@Example.COM ']);

        expect($user->fresh()->email)->toBe('ana@example.com');
    });

    test('el estado se deriva de la contraseña y la desactivación', function () {
        $active = User::factory()->create();
        $pending = User::factory()->pending()->create();
        $inactive = User::factory()->inactive()->create();
        $inactivePending = User::factory()->pending()->inactive()->create();

        expect($active->status())->toBe(UserStatus::Active)
            ->and($pending->status())->toBe(UserStatus::Pending)
            ->and($inactive->status())->toBe(UserStatus::Inactive)
            ->and($inactivePending->status())->toBe(UserStatus::Inactive)
            ->and(User::active()->pluck('id')->all())->toBe([$active->id])
            ->and(User::pending()->pluck('id')->all())->toBe([$pending->id])
            ->and(User::inactive()->orderBy('id')->pluck('id')->all())->toBe([$inactive->id, $inactivePending->id]);
    });

    test('la auditoría registra quién creó y modificó solo si hay usuario autenticado', function () {
        $withoutAuth = User::factory()->create();
        expect($withoutAuth->created_by)->toBeNull()
            ->and($withoutAuth->updated_by)->toBeNull();

        $actor = User::factory()->create();
        $this->actingAs($actor);

        $created = User::factory()->create();
        expect($created->created_by)->toBe($actor->id)
            ->and($created->updated_by)->toBe($actor->id);

        $withoutAuth->update(['name' => 'Otro']);
        expect($withoutAuth->fresh()->updated_by)->toBe($actor->id)
            ->and($withoutAuth->creator)->toBeNull()
            ->and($created->creator->is($actor))->toBeTrue()
            ->and($created->updater->is($actor))->toBeTrue();
    });

    test('cambios técnicos (remember_token, último acceso) no cuentan como modificación', function () {
        $user = User::factory()->create();
        $this->actingAs(User::factory()->create());

        $user->forceFill(['remember_token' => 'nuevo', 'last_login_at' => now()])->save();

        expect($user->fresh()->updated_by)->toBeNull();
    });

    test('si se elimina quien creó al usuario, la auditoría queda en null', function () {
        $creator = User::factory()->pending()->create();
        $user = User::factory()->create();
        $user->forceFill(['created_by' => $creator->id, 'updated_by' => $creator->id])->save();

        $creator->delete();

        $user->refresh();
        expect($user->created_by)->toBeNull()
            ->and($user->updated_by)->toBeNull();
    });
});
