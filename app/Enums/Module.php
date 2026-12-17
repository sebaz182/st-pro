<?php

namespace App\Enums;

/**
 * Optional modules the administrator switches on and off (docs/proyecto.md
 * section 1.6). The core is not a module: it is always on. The state lives in
 * settings ("modules.<key>", see App\Support\Modules). Which permissions
 * belong to a module is declared in PermissionName::module().
 */
enum Module: string
{
    case Agenda = 'agenda';
    case Stock = 'stock';
    case Whatsapp = 'whatsapp';
    case OnlineBooking = 'online_booking';

    public function label(): string
    {
        return __('modules.labels.'.$this->value);
    }

    public function description(): string
    {
        return __('modules.descriptions.'.$this->value);
    }

    /**
     * Modules that must be on for this one to be on.
     *
     * @return list<self>
     */
    public function dependencies(): array
    {
        return match ($this) {
            self::OnlineBooking => [self::Agenda],
            default => [],
        };
    }

    /**
     * Whether the module exists in this version (config stpro.available_modules:
     * only "agenda" in version 1). The others are listed as "coming soon" and
     * cannot be switched on.
     */
    public function isAvailable(): bool
    {
        return in_array($this->value, (array) config('stpro.available_modules', [self::Agenda->value]), true);
    }

    /**
     * Permissions that only make sense with the module on.
     *
     * @return list<PermissionName>
     */
    public function permissions(): array
    {
        return array_values(array_filter(
            PermissionName::cases(),
            fn (PermissionName $permission) => $permission->module() === $this,
        ));
    }

    /**
     * Settings key that stores the state.
     */
    public function settingKey(): string
    {
        return 'modules.'.$this->value;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
