<?php

namespace App\Enums;

use App\Support\Modules;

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

    case SettingsBusiness = 'settings.business';
    case SettingsWorkshop = 'settings.workshop';
    case SettingsAgenda = 'settings.agenda';
    case SettingsModules = 'settings.modules';

    case ClientsView = 'clients.view';
    case ClientsCreate = 'clients.create';
    case ClientsUpdate = 'clients.update';
    case ClientsDelete = 'clients.delete';
    case ClientsHistory = 'clients.history';

    // Work orders: core (Step 3) and Step 4. The rest (quote, collect, deliver...) arrives with its step.
    case WorkOrdersView = 'work_orders.view';
    case WorkOrdersCreate = 'work_orders.create';
    case WorkOrdersUpdate = 'work_orders.update';
    case WorkOrdersAssign = 'work_orders.assign';
    case WorkOrdersDiagnose = 'work_orders.diagnose';
    case WorkOrdersDecide = 'work_orders.decide';
    case WorkOrdersCancel = 'work_orders.cancel';
    case WorkOrdersViewPassword = 'work_orders.view_password';
    case WorkOrdersHistory = 'work_orders.history';
    case WorkOrdersNotesAll = 'work_orders.notes_all';
    case WorkOrdersQuote = 'work_orders.quote';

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
            self::ActivityView,
            self::SettingsBusiness, self::SettingsWorkshop, self::SettingsAgenda, self::SettingsModules,
            self::ClientsDelete, self::ClientsHistory, self::WorkOrdersNotesAll => [DefaultRole::Admin],
            self::ClientsView, self::ClientsCreate, self::ClientsUpdate, self::WorkOrdersCreate => [DefaultRole::Admin, DefaultRole::Reception],
            self::WorkOrdersAssign, self::WorkOrdersCancel => [DefaultRole::Admin, DefaultRole::Reception],
            self::WorkOrdersDiagnose, self::WorkOrdersQuote, self::WorkOrdersViewPassword, self::WorkOrdersHistory => [DefaultRole::Admin, DefaultRole::Technician],
            self::WorkOrdersView, self::WorkOrdersUpdate, self::WorkOrdersDecide => [DefaultRole::Admin, DefaultRole::Reception, DefaultRole::Technician],
        };
    }

    /**
     * Module the permission belongs to, or null for the core (always on).
     * Permissions of a switched-off module are hidden from the roles screen
     * (docs/proyecto.md 1.6); each module adds its cases here.
     */
    public function module(): ?Module
    {
        return match ($this) {
            self::SettingsAgenda => Module::Agenda,
            default => null,
        };
    }

    /**
     * Whether the permission is shown: the core ones always, the others only
     * while their module is switched on.
     */
    public function isVisible(): bool
    {
        $module = $this->module();

        return $module === null || Modules::enabled($module);
    }

    /**
     * Permissions that are not hidden by a switched-off module.
     *
     * @return list<self>
     */
    public static function visible(): array
    {
        return array_values(array_filter(self::cases(), fn (self $permission) => $permission->isVisible()));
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
