<?php

namespace Database\Factories;

use App\Enums\DefaultRole;
use App\Enums\PermissionName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state: an active user with a password.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => Str::lower(fake()->unique()->safeEmail()),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'is_technician' => false,
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * A user with a pending invitation: no password and email not verified.
     */
    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'password' => null,
            'email_verified_at' => null,
        ]);
    }

    /**
     * A deactivated user.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'deactivated_at' => now(),
        ]);
    }

    /**
     * A user that can be assigned as technician.
     */
    public function technician(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_technician' => true,
        ]);
    }

    /**
     * A user with the system administrator role, which holds every permission.
     * Creates the permissions and the role if they do not exist yet.
     */
    public function admin(): static
    {
        return $this->afterCreating(function (User $user) {
            foreach (PermissionName::values() as $name) {
                Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            }

            $role = Role::findByKey(Role::ADMIN) ?? new Role(['name' => DefaultRole::Admin->defaultName(), 'guard_name' => 'web']);

            if (! $role->exists || ! $role->is_system) {
                $role->forceFill(['key' => Role::ADMIN, 'is_system' => true])->save();
            }

            $role->syncPermissions(PermissionName::values());

            $user->assignRole($role);
        });
    }
}
