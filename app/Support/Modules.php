<?php

namespace App\Support;

use App\Enums\Module;

/**
 * State of the optional modules (docs/proyecto.md 1.6), read from the
 * settings "modules.<key>". A module is on when it exists in this version,
 * is switched on and its dependencies are on.
 */
final class Modules
{
    public static function enabled(Module $module): bool
    {
        if (! $module->isAvailable() || ! AppSettings::instance()->bool($module->settingKey())) {
            return false;
        }

        foreach ($module->dependencies() as $dependency) {
            if (! self::enabled($dependency)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<Module>
     */
    public static function active(): array
    {
        return array_values(array_filter(Module::cases(), self::enabled(...)));
    }

    /**
     * @return list<string>
     */
    public static function activeKeys(): array
    {
        return array_map(fn (Module $module) => $module->value, self::active());
    }
}
