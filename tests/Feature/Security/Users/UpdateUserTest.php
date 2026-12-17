<?php

use App\Actions\Security\UpdateUser;
use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Models\Role;
use App\Models\User;
use App\Notifications\EmailChangedNotification;
use App\Notifications\UserInvitationNotification;
use Database\Seeders\DefaultRolesSeeder;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedPermissions();
    Notification::fake();
    $this->admin = User::factory()->admin()->create(['name' => 'Admin']);
});

describe('formulario de edición', function () {
    test('muestra los datos del usuario, su auditoría y las acciones posibles', function () {
        $role = roleWithPermissions([PermissionName::UsersView], 'Soporte');
        $user = User::factory()->create(['name' => 'Ana', 'created_by' => $this->admin->id, 'updated_by' => $this->admin->id]);
        $user->assignRole($role);

        $this->actingAs($this->admin)
            ->get(route('users.edit', $user))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('users/Edit')
                ->where('user.id', $user->id)
                ->where('user.name', 'Ana')
                ->where('user.status', 'active')
                ->where('user.role_ids', [$role->id])
                ->where('user.created_by', 'Admin')
                ->where('user.updated_by', 'Admin')
                ->where('user.is_self', false)
                ->missing('user.password')
                ->missing('user.remember_token')
                ->has('roles', 2)
                ->where('can.assign_roles', true)
                ->where('can.deactivate', true)
                ->where('can.delete', false)
                ->where('can.send_password_reset', true));
    });

    test('sobre sí mismo no ofrece cambiar roles', function () {
        $this->actingAs($this->admin)
            ->get(route('users.edit', $this->admin))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('user.is_self', true)
                ->where('can.assign_roles', false)
                ->where('can.deactivate', false));
    });

    test('no deja editar a un usuario con permisos que el actor no tiene', function () {
        $actor = userWithPermissions([PermissionName::UsersView, PermissionName::UsersUpdate, PermissionName::RolesAssign, PermissionName::RolesCreate]);

        $this->actingAs($actor)->get(route('users.edit', $this->admin))->assertForbidden();
    });
});

describe('modificación', function () {
    test('cambia el nombre y registra quién modificó', function () {
        $user = User::factory()->create(['name' => 'Ana']);

        $this->actingAs($this->admin)
            ->put(route('users.update', $user), ['name' => 'Ana María', 'email' => $user->email])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('success', __('users.flash.updated'));

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Ana María', 'updated_by' => $this->admin->id]);

        $activity = Activity::query()->whereMorphedTo('subject', $user)->where('event', 'updated')->sole();
        expect($activity->causer->is($this->admin))->toBeTrue()
            ->and($activity->properties->toArray())->toEqual([
                'old' => ['name' => 'Ana'],
                'attributes' => ['name' => 'Ana María'],
            ]);
    });

    test('cambia los roles y registra antes y después', function () {
        $support = roleWithPermissions([PermissionName::UsersView], 'Soporte');
        $sales = roleWithPermissions([PermissionName::RolesView], 'Ventas');
        $user = User::factory()->create();
        $user->assignRole($support);

        $this->actingAs($this->admin)
            ->put(route('users.update', $user), ['name' => $user->name, 'email' => $user->email, 'roles' => [$sales->id]])
            ->assertSessionHasNoErrors();

        expect($user->fresh()->getRoleNames()->all())->toBe(['Ventas']);

        $activity = Activity::query()->where('event', 'roles_changed')->sole();
        expect($activity->subject->is($user))->toBeTrue()
            ->and($activity->causer->is($this->admin))->toBeTrue()
            ->and($activity->properties->toArray())->toBe([
                'old' => ['roles' => ['Soporte']],
                'attributes' => ['roles' => ['Ventas']],
            ]);
    });

    test('sin mandar roles no los toca', function () {
        $user = User::factory()->create();
        $user->assignRole(roleWithPermissions([], 'Soporte'));

        $this->actingAs($this->admin)
            ->put(route('users.update', $user), ['name' => 'Otro', 'email' => $user->email])
            ->assertSessionHasNoErrors();

        expect($user->fresh()->getRoleNames()->all())->toBe(['Soporte']);
    });

    test('con users.update pero sin roles.assign puede editar sin mandar roles', function () {
        $actor = userWithPermissions([PermissionName::UsersUpdate]);
        $user = User::factory()->create();

        $this->actingAs($actor)
            ->put(route('users.update', $user), ['name' => 'Otro', 'email' => $user->email])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Otro', 'updated_by' => $actor->id]);
    });

    test('mandar roles sin roles.assign da 403 y no cambia nada', function () {
        $actor = userWithPermissions([PermissionName::UsersUpdate]);
        $user = User::factory()->create(['name' => 'Ana']);

        $this->actingAs($actor)
            ->put(route('users.update', $user), ['name' => 'Otro', 'email' => $user->email, 'roles' => []])
            ->assertForbidden();

        expect($user->fresh()->name)->toBe('Ana');
    });

    test('no deja modificar a un usuario con permisos que el actor no tiene', function () {
        $actor = userWithPermissions([PermissionName::UsersUpdate]);
        $target = userWithPermissions([PermissionName::RolesDelete]);

        $this->actingAs($actor)
            ->put(route('users.update', $target), ['name' => 'Otro', 'email' => $target->email])
            ->assertForbidden();
    });

    test('no deja asignar un rol con permisos que el actor no tiene', function () {
        $actor = userWithPermissions([PermissionName::UsersView, PermissionName::UsersUpdate, PermissionName::RolesAssign, PermissionName::RolesCreate]);
        $target = User::factory()->create();

        $this->actingAs($actor)
            ->put(route('users.update', $target), ['name' => 'T', 'email' => $target->email, 'roles' => [adminRole()->id]])
            ->assertInvalid(['roles' => __('users.validation.role_not_grantable', ['role' => 'Administrador'])]);

        expect($target->fresh()->hasRole(adminRole()))->toBeFalse();
    });
});

describe('roles propios y último administrador', function () {
    test('nadie puede cambiar sus propios roles', function () {
        $this->actingAs($this->admin)
            ->put(route('users.update', $this->admin), ['name' => 'Admin', 'email' => $this->admin->email, 'roles' => []])
            ->assertInvalid(['roles' => __('users.validation.cannot_change_own_roles')]);

        expect($this->admin->fresh()->hasRole(adminRole()))->toBeTrue();
    });

    test('puede guardarse a sí mismo si manda los mismos roles', function () {
        $this->actingAs($this->admin)
            ->put(route('users.update', $this->admin), ['name' => 'Admin Nuevo', 'email' => $this->admin->email, 'roles' => [adminRole()->id]])
            ->assertSessionHasNoErrors();

        expect($this->admin->fresh()->name)->toBe('Admin Nuevo');
    });

    test('no se le puede quitar el rol Administrador al último administrador activo', function () {
        // Another inactive admin does not count; the actor holds every permission without the admin role.
        User::factory()->admin()->inactive()->create();
        $actor = userWithAllPermissionsExcept();

        $this->actingAs($actor)
            ->put(route('users.update', $this->admin), ['name' => 'Admin', 'email' => $this->admin->email, 'roles' => []])
            ->assertInvalid(['roles' => __('users.validation.last_admin_roles')]);

        expect($this->admin->fresh()->hasRole(adminRole()))->toBeTrue();
    });

    test('se le puede quitar el rol Administrador si queda otro administrador activo', function () {
        $other = User::factory()->admin()->create();

        $this->actingAs($this->admin)
            ->put(route('users.update', $other), ['name' => $other->name, 'email' => $other->email, 'roles' => []])
            ->assertSessionHasNoErrors();

        expect($other->fresh()->hasRole(adminRole()))->toBeFalse();
    });
});

describe('validación', function () {
    test('un email de otro usuario, con otras mayúsculas, da 422', function () {
        User::factory()->create(['email' => 'ocupado@example.com']);
        $user = User::factory()->create();

        $this->actingAs($this->admin)
            ->putJson(route('users.update', $user), ['name' => $user->name, 'email' => 'OCUPADO@example.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => __('users.validation.email_taken')]);
    });

    test('conservar el propio email no choca con la unicidad', function () {
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->actingAs($this->admin)
            ->put(route('users.update', $user), ['name' => 'Ana', 'email' => 'ANA@example.com'])
            ->assertSessionHasNoErrors();
    });

    test('rechaza datos inválidos', function (array $payload, string $field) {
        $user = User::factory()->create(['name' => 'Ana']);

        $this->actingAs($this->admin)
            ->putJson(route('users.update', $user), ['name' => 'Ana', 'email' => $user->email, ...$payload])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    })->with([
        'sin nombre' => [['name' => ''], 'name'],
        'nombre de más de 255' => [['name' => str_repeat('a', 256)], 'name'],
        'sin email' => [['email' => ''], 'email'],
        'email inválido' => [['email' => 'no-es-un-email'], 'email'],
        'rol inexistente' => [['roles' => [999999]], 'roles.0'],
    ]);
});

describe('cambio de email de un pendiente', function () {
    test('borra la invitación vieja y manda una nueva al email nuevo', function () {
        $pending = User::factory()->pending()->create(['email' => 'old@example.com']);
        $oldToken = Password::broker('invitations')->createToken($pending);

        $this->actingAs($this->admin)
            ->put(route('users.update', $pending), ['name' => $pending->name, 'email' => 'new@example.com'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', __('users.flash.updated_invitation_sent', ['email' => 'new@example.com']));

        $pending->refresh();
        expect(DB::table('user_invitation_tokens')->where('email', 'old@example.com')->exists())->toBeFalse()
            ->and(invitationTokenExists($pending))->toBeTrue()
            ->and(Password::broker('invitations')->tokenExists($pending, $oldToken))->toBeFalse();

        $newToken = null;
        Notification::assertSentTo($pending, UserInvitationNotification::class, function (UserInvitationNotification $notification) use ($pending, &$newToken) {
            $newToken = $notification->token;

            return str_contains($notification->invitationUrl($pending), 'email='.urlencode('new@example.com'));
        });
        Notification::assertSentOnDemandTimes(EmailChangedNotification::class, 0);

        expect(Password::broker('invitations')->tokenExists($pending, $newToken))->toBeTrue()
            ->and(Activity::query()->where('event', 'invitation_sent')->whereMorphedTo('subject', $pending)->sole()->causer->is($this->admin))->toBeTrue();
    });

    test('el link viejo deja de servir y el nuevo activa la cuenta', function () {
        $pending = User::factory()->pending()->create(['email' => 'old@example.com']);
        $oldToken = Password::broker('invitations')->createToken($pending);
        $this->actingAs($this->admin)->put(route('users.update', $pending), ['name' => $pending->name, 'email' => 'new@example.com']);

        $newToken = null;
        Notification::assertSentTo($pending, UserInvitationNotification::class, function (UserInvitationNotification $notification) use (&$newToken) {
            $newToken = $notification->token;

            return true;
        });
        auth()->logout();

        $accept = fn (string $email, string $token) => $this->post(route('invitation.accept'), [
            'email' => $email, 'token' => $token, 'password' => 'secreta123', 'password_confirmation' => 'secreta123',
        ]);

        $accept('old@example.com', $oldToken)->assertSessionHasErrors('email');
        $accept('new@example.com', $oldToken)->assertSessionHasErrors('email');
        $accept('new@example.com', $newToken)->assertSessionHasNoErrors();

        expect($pending->fresh()->isActive())->toBeTrue();
    });
});

describe('cambio de email de un activo', function () {
    test('cierra sus sesiones, invalida "recordarme", avisa al correo anterior y registra el cambio', function () {
        $user = User::factory()->create(['name' => 'Ana Pérez', 'email' => 'old@example.com']);
        $other = User::factory()->create();
        $rememberToken = $user->remember_token;
        insertSession('ana-laptop', $user);
        insertSession('ana-phone', $user);
        insertSession('someone-else', $other);

        $this->actingAs($this->admin)
            ->put(route('users.update', $user), ['name' => 'Ana Pérez', 'email' => 'ana.nueva@example.com'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('success', __('users.flash.updated_email_changed'));

        $user->refresh();
        expect($user->email)->toBe('ana.nueva@example.com')
            ->and($user->remember_token)->not->toBe($rememberToken)
            ->and(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse()
            ->and(DB::table('sessions')->where('id', 'someone-else')->exists())->toBeTrue();

        Notification::assertSentOnDemand(
            EmailChangedNotification::class,
            function (EmailChangedNotification $notification, array $channels, AnonymousNotifiable $notifiable) use ($user) {
                $mail = $notification->toMail($notifiable);
                $text = implode("\n", [...$mail->introLines, ...$mail->outroLines]);

                expect($notifiable->routes['mail'])->toBe('old@example.com')
                    ->and($mail->actionUrl)->toBeNull()
                    ->and($text)->toContain('a***@example.com')
                    ->and($text)->not->toContain('ana.nueva@example.com')
                    ->and($text)->toContain('contactá a un administrador')
                    ->and($text)->toContain($notification->changedAt->format('d/m/Y'))
                    ->and($text)->not->toContain($user->remember_token);

                return true;
            },
        );
        Notification::assertNothingSentTo($user);

        $activity = Activity::query()->where('event', ActivityEvent::EmailChanged->value)->sole();
        expect($activity->log_name)->toBe('security')
            ->and($activity->causer->is($this->admin))->toBeTrue()
            ->and($activity->subject->is($user))->toBeTrue()
            ->and($activity->properties->toArray())->toBe([
                'old' => ['email' => 'old@example.com'],
                'attributes' => ['email' => 'ana.nueva@example.com'],
            ]);
    });

    test('al cambiar el email de otro usuario se cierran todas sus sesiones aunque coincida el id de la sesión actual', function () {
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['email' => 'old@example.com']);
        insertSession('ana-laptop', $user);
        insertSession('ana-phone', $user);

        $this->actingAs($this->admin)
            ->put(route('users.update', $user), ['name' => $user->name, 'email' => 'new@example.com'])
            ->assertSessionHasNoErrors();

        expect(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse();
        $this->assertAuthenticatedAs($this->admin);
    });
});

describe('permiso para cambiar el email (users.change_email)', function () {
    test('sin users.change_email cambiar el email de otro da 403 y no cambia nada', function () {
        $actor = userWithAllPermissionsExcept(PermissionName::UsersChangeEmail);
        $user = User::factory()->create(['name' => 'Ana', 'email' => 'ana@example.com']);

        $this->actingAs($actor)
            ->put(route('users.update', $user), ['name' => 'Ana', 'email' => 'ana.nueva@example.com'])
            ->assertForbidden();

        expect($user->fresh()->email)->toBe('ana@example.com');
        Notification::assertNothingSent();
    });

    test('sin users.change_email se puede cambiar solo el nombre (el email igual, con otras mayúsculas, no cuenta como cambio)', function () {
        $actor = userWithAllPermissionsExcept(PermissionName::UsersChangeEmail);
        $user = User::factory()->create(['name' => 'Ana', 'email' => 'ana@example.com']);

        $this->actingAs($actor)
            ->put(route('users.update', $user), ['name' => 'Ana María', 'email' => 'ANA@example.com '])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', __('users.flash.updated'));

        expect($user->fresh())->name->toBe('Ana María')->email->toBe('ana@example.com');
    });

    test('con users.change_email cambia el email de otro usuario', function () {
        $actor = userWithPermissions([PermissionName::UsersUpdate, PermissionName::UsersChangeEmail]);
        $user = User::factory()->create(['email' => 'ana@example.com']);
        insertSession('ana-laptop', $user);

        $this->actingAs($actor)
            ->put(route('users.update', $user), ['name' => $user->name, 'email' => 'ana.nueva@example.com'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', __('users.flash.updated_email_changed'));

        expect($user->fresh()->email)->toBe('ana.nueva@example.com')
            ->and(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse()
            ->and(Activity::query()->where('event', ActivityEvent::EmailChanged->value)->sole()->causer->is($actor))->toBeTrue();
        Notification::assertSentOnDemand(EmailChangedNotification::class);
    });

    test('con users.change_email se mantiene la regla de subconjunto', function () {
        $actor = userWithPermissions([PermissionName::UsersUpdate, PermissionName::UsersChangeEmail]);
        $user = userWithPermissions([PermissionName::UsersUpdate, PermissionName::RolesView]);

        $this->actingAs($actor)
            ->put(route('users.update', $user), ['name' => $user->name, 'email' => 'otro@example.com'])
            ->assertForbidden();
    });

    test('nadie cambia su propio email, ni siquiera un admin: error de validación', function () {
        $this->admin->forceFill(['email' => 'admin@example.com'])->save();

        $this->actingAs($this->admin)
            ->put(route('users.update', $this->admin), ['name' => 'Admin', 'email' => 'admin.nuevo@example.com'])
            ->assertInvalid(['email' => __('users.validation.cannot_change_own_email')]);

        expect($this->admin->fresh()->email)->toBe('admin@example.com');
        Notification::assertNothingSent();
        $this->assertAuthenticatedAs($this->admin);
    });

    test('sin users.change_email el propio email también da error de validación (no 403)', function () {
        $actor = userWithAllPermissionsExcept(PermissionName::UsersChangeEmail);

        $this->actingAs($actor)
            ->put(route('users.update', $actor), ['name' => $actor->name, 'email' => 'yo.nuevo@example.com'])
            ->assertInvalid(['email' => __('users.validation.cannot_change_own_email')]);
    });

    test('se puede editar el propio nombre si el email no cambia', function () {
        $this->actingAs($this->admin)
            ->put(route('users.update', $this->admin), ['name' => 'Admin Nuevo', 'email' => $this->admin->email])
            ->assertSessionHasNoErrors();

        expect($this->admin->fresh()->name)->toBe('Admin Nuevo');
    });

    test('la acción UpdateUser también rechaza el cambio del propio email', function () {
        app(UpdateUser::class)->handle($this->admin, $this->admin, ['name' => 'Admin', 'email' => 'otro@example.com']);
    })->throws(ValidationException::class);

    test('la prop can.change_email', function () {
        $user = User::factory()->create();

        $this->actingAs($this->admin)->get(route('users.edit', $user))
            ->assertInertia(fn (Assert $page) => $page->where('can.change_email', true)->etc());

        $this->actingAs($this->admin)->get(route('users.edit', $this->admin))
            ->assertInertia(fn (Assert $page) => $page->where('can.change_email', false)->etc());

        $this->actingAs(userWithAllPermissionsExcept(PermissionName::UsersChangeEmail))->get(route('users.edit', $user))
            ->assertInertia(fn (Assert $page) => $page->where('can.change_email', false)->etc());
    });

    test('PermissionSeeder da users.change_email a admin y DefaultRolesSeeder no a los roles de ejemplo', function () {
        $this->seed(DefaultRolesSeeder::class);

        expect(adminRole()->hasPermissionTo(PermissionName::UsersChangeEmail->value))->toBeTrue()
            ->and(Role::query()->whereIn('name', ['Soporte', 'Administración'])->get()
                ->filter(fn ($role) => $role->hasPermissionTo(PermissionName::UsersChangeEmail->value)))->toBeEmpty();
    });

    test('borra los tokens de restablecimiento del correo anterior', function () {
        $user = User::factory()->create(['email' => 'old@example.com']);
        Password::broker('users')->createToken($user);

        $this->actingAs($this->admin)
            ->put(route('users.update', $user), ['name' => $user->name, 'email' => 'new@example.com'])
            ->assertSessionHasNoErrors();

        expect(DB::table('password_reset_tokens')->where('email', 'old@example.com')->exists())->toBeFalse();
    });

    test('si el email no cambia no cierra sesiones ni avisa', function () {
        $user = User::factory()->create(['email' => 'same@example.com']);
        $rememberToken = $user->remember_token;
        insertSession('ana-laptop', $user);

        $this->actingAs($this->admin)
            ->put(route('users.update', $user), ['name' => 'Otro nombre', 'email' => 'SAME@example.com'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', __('users.flash.updated'));

        expect($user->fresh()->remember_token)->toBe($rememberToken)
            ->and(DB::table('sessions')->where('id', 'ana-laptop')->exists())->toBeTrue()
            ->and(Activity::query()->where('event', ActivityEvent::EmailChanged->value)->exists())->toBeFalse();
        Notification::assertNothingSent();
    });

    test('sin users.update da 403 y la cuenta queda intacta', function () {
        $actor = userWithPermissions([PermissionName::UsersView]);
        $user = User::factory()->create(['email' => 'old@example.com']);
        $rememberToken = $user->remember_token;
        insertSession('ana-laptop', $user);

        $this->actingAs($actor)
            ->put(route('users.update', $user), ['name' => $user->name, 'email' => 'new@example.com'])
            ->assertForbidden();

        $user->refresh();
        expect($user->email)->toBe('old@example.com')
            ->and($user->remember_token)->toBe($rememberToken)
            ->and(DB::table('sessions')->where('id', 'ana-laptop')->exists())->toBeTrue();
        Notification::assertNothingSent();
    });
});
