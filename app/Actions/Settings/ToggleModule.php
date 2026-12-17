<?php

namespace App\Actions\Settings;

use App\Enums\Module;
use App\Support\AppSettings;
use App\Support\Modules;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Switches a module on or off (docs/proyecto.md 1.6). It does not delete any
 * data. A module cannot be switched on without its dependencies, nor off
 * while another module that is on depends on it. The change is logged
 * ("settings" log) by the Setting model.
 */
class ToggleModule
{
    public function handle(Module $module, bool $enabled): void
    {
        $this->validate($module, $enabled);

        DB::transaction(function () use ($module, $enabled) {
            AppSettings::instance()->set($module->settingKey(), $enabled);
        });
    }

    private function validate(Module $module, bool $enabled): void
    {
        if ($enabled) {
            if (! $module->isAvailable()) {
                $this->fail(__('modules.validation.unavailable', ['module' => $module->label()]));
            }

            $missing = array_filter($module->dependencies(), fn (Module $dependency) => ! Modules::enabled($dependency));

            if ($missing !== []) {
                $this->fail(__('modules.validation.missing_dependencies', [
                    'module' => $module->label(),
                    'dependencies' => $this->labels($missing),
                ]));
            }

            return;
        }

        $dependents = array_filter(
            Module::cases(),
            fn (Module $other) => in_array($module, $other->dependencies(), true) && Modules::enabled($other),
        );

        if ($dependents !== []) {
            $this->fail(__('modules.validation.required_by', [
                'module' => $module->label(),
                'dependents' => $this->labels($dependents),
            ]));
        }
    }

    /**
     * @param  array<int, Module>  $modules
     */
    private function labels(array $modules): string
    {
        return implode(', ', array_map(fn (Module $module) => $module->label(), $modules));
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['module' => $message]);
    }
}
