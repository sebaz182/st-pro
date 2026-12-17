<?php

namespace App\Enums;

/**
 * Permission list (docs/proyecto.md section 2.2). Policies check these
 * names, never role names. Every case declares the default roles that receive
 * it (defaultRoles()); the administrator always receives every permission
 * (PermissionSeeder). Each module adds its cases here.
 */
enum PermissionName: string
{
    case UsersView = 'users.view';
    case UsersCreate = 'users.create';
    case UsersUpdate = 'users.update';
    case UsersDeactivate = 'users.deactivate';
    case UsersDelete = 'users.delete';
    case UsersChangeEmail = 'users.change_email';

    case RolesView = 'roles.view';
    case RolesCreate = 'roles.create';
    case RolesUpdate = 'roles.update';
    case RolesDelete = 'roles.delete';
    case RolesAssign = 'roles.assign';

    case ActivityView = 'activity.view';

    /**
     * Default roles that receive the permission. The administrator is always
     * included: PermissionSeeder grants it every permission anyway.
     *
     * @return list<DefaultRole>
     */
    public function defaultRoles(): array
    {
        return match ($this) {
            self::UsersView, self::UsersCreate, self::UsersUpdate, self::UsersDeactivate,
            self::UsersDelete, self::UsersChangeEmail,
            self::RolesView, self::RolesCreate, self::RolesUpdate, self::RolesDelete, self::RolesAssign,
            self::ActivityView => [DefaultRole::Admin],
        };
    }

    /**
     * Permissions a default role receives.
     *
     * @return list<self>
     */
    public static function forDefaultRole(DefaultRole $role): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $permission) => in_array($role, $permission->defaultRoles(), true),
        ));
    }

    /**
     * Human readable label, translated from lang/<locale>/permissions.php.
     */
    public function label(): string
    {
        return __('permissions.'.$this->value);
    }

    /**
     * All permission names as plain strings.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
