<?php

use App\Enums\PermissionName;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedPermissions();
    $this->admin = User::factory()->admin()->create();
});

test('elimina un rol sin usuarios y lo registra', function () {
    $role = roleWithPermissions([PermissionName::UsersView], 'Soporte');

    $this->actingAs($this->admin)
        ->delete(route('roles.destroy', $role))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('roles.index'))
        ->assertSessionHas('success', __('roles.flash.deleted'));

    $this->assertModelMissing($role);
    $this->assertDatabaseMissing('role_has_permissions', ['role_id' => $role->id]);

    $activity = Activity::query()->where('event', 'deleted')->sole();
    expect($activity->causer->is($this->admin))->toBeTrue()
        ->and($activity->subject_id)->toBe($role->id)
        ->and($activity->properties['old'])->toBe(['name' => 'Soporte']);
});

test('no se elimina un rol que tiene usuarios', function () {
    $role = roleWithPermissions([], 'Soporte');
    User::factory()->inactive()->create()->assignRole($role);

    $this->actingAs($this->admin)
        ->delete(route('roles.destroy', $role))
        ->assertInvalid(['role' => __('roles.validation.has_users')]);

    $this->assertModelExists($role);
});

test('el rol del sistema no se elimina', function () {
    $admin = adminRole();

    $this->actingAs($this->admin)->delete(route('roles.destroy', $admin))->assertForbidden();

    $this->assertModelExists($admin);
});

test('sin roles.delete da 403 y el rol sigue existiendo', function () {
    $role = roleWithPermissions([], 'Soporte');

    $this->actingAs(userWithAllPermissionsExcept(PermissionName::RolesDelete))
        ->delete(route('roles.destroy', $role))
        ->assertForbidden();

    $this->assertModelExists($role);
});
