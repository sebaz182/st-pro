<?php

use App\Enums\PermissionName;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedPermissions();
    Notification::fake();
    $this->admin = User::factory()->admin()->create();
});

test('elimina definitivamente a un usuario pendiente, con sus roles y su invitación', function () {
    $pending = User::factory()->pending()->create(['name' => 'Ana', 'email' => 'ana@example.com']);
    $pending->assignRole(roleWithPermissions([PermissionName::UsersView]));
    $pending->sendInvitation();

    $this->actingAs($this->admin)
        ->delete(route('users.destroy', $pending))
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('success', __('users.flash.deleted'));

    $this->assertModelMissing($pending);
    $this->assertDatabaseMissing('model_has_roles', ['model_id' => $pending->id, 'model_type' => $pending->getMorphClass()]);
    $this->assertDatabaseMissing('user_invitation_tokens', ['email' => 'ana@example.com']);
});

test('registra la eliminación conservando nombre y email', function () {
    $pending = User::factory()->pending()->create(['name' => 'Ana', 'email' => 'ana@example.com']);

    $this->actingAs($this->admin)->delete(route('users.destroy', $pending));

    $activity = Activity::query()->where('event', 'deleted')->sole();
    expect($activity->causer->is($this->admin))->toBeTrue()
        ->and($activity->subject_id)->toBe($pending->id)
        ->and($activity->properties['old'])->toMatchArray(['name' => 'Ana', 'email' => 'ana@example.com']);
});

test('solo se eliminan pendientes: activos e inactivos se desactivan', function (User $user) {
    $this->actingAs($this->admin)->delete(route('users.destroy', $user))->assertForbidden();

    $this->assertModelExists($user);
})->with([
    'activo' => fn () => User::factory()->create(),
    'inactivo' => fn () => User::factory()->inactive()->create(),
]);

test('no deja eliminar a un pendiente con permisos que el actor no tiene', function () {
    $actor = userWithPermissions([PermissionName::UsersDelete]);
    $pending = userWithPermissions([PermissionName::RolesDelete], User::factory()->pending()->create());

    $this->actingAs($actor)->delete(route('users.destroy', $pending))->assertForbidden();

    $this->assertModelExists($pending);
});

test('sin users.delete da 403 y el pendiente sigue existiendo', function () {
    $pending = User::factory()->pending()->create();

    $this->actingAs(userWithAllPermissionsExcept(PermissionName::UsersDelete))
        ->delete(route('users.destroy', $pending))
        ->assertForbidden();

    $this->assertModelExists($pending);
});
