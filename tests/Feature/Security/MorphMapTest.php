<?php

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\ClassMorphViolationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Spatie\Permission\Models\Permission;

test('los modelos de seguridad usan su alias en las columnas polimórficas', function () {
    expect((new User)->getMorphClass())->toBe('user')
        ->and((new Role)->getMorphClass())->toBe('role')
        ->and(Relation::getMorphedModel('user'))->toBe(User::class)
        ->and(Relation::getMorphedModel('role'))->toBe(Role::class)
        ->and(Relation::getMorphedModel('permission'))->toBe(Permission::class);
});

test('el registro de actividad guarda el alias y no el nombre de la clase', function () {
    $admin = User::factory()->create();

    activity()->causedBy($admin)->performedOn($admin)->log('prueba');

    $this->assertDatabaseHas('activity_log', [
        'description' => 'prueba',
        'subject_type' => 'user',
        'causer_type' => 'user',
    ]);
});

test('un modelo sin alias lanza una excepción en lugar de guardar su clase', function () {
    $model = new class extends Model {};

    expect(fn () => $model->getMorphClass())->toThrow(ClassMorphViolationException::class);
});
