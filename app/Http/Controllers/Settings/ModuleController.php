<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Settings\ToggleModule;
use App\Enums\Module;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateModuleRequest;
use App\Support\Modules;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings > Módulos: switch the optional modules on and off (docs 1.6).
 */
class ModuleController extends Controller
{
    public function index(): Response
    {
        $this->authorize('viewAny', Module::class);

        return Inertia::render('settings/Modules', [
            'modules' => array_map(fn (Module $module) => $this->serialize($module), Module::cases()),
        ]);
    }

    public function update(UpdateModuleRequest $request, Module $module, ToggleModule $toggle): RedirectResponse
    {
        $enabled = $request->boolean('enabled');

        $toggle->handle($module, $enabled);

        return to_route('modules.index')->with('success', __(
            $enabled ? 'modules.flash.enabled' : 'modules.flash.disabled',
            ['module' => $module->label()],
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(Module $module): array
    {
        $enabled = Modules::enabled($module);
        $missing = array_filter($module->dependencies(), fn (Module $dependency) => ! Modules::enabled($dependency));
        $dependents = array_filter(
            Module::cases(),
            fn (Module $other) => in_array($module, $other->dependencies(), true) && Modules::enabled($other),
        );

        return [
            'key' => $module->value,
            'label' => $module->label(),
            'description' => $module->description(),
            'available' => $module->isAvailable(),
            'enabled' => $enabled,
            'dependencies' => array_map(fn (Module $dependency) => ['key' => $dependency->value, 'label' => $dependency->label()], $module->dependencies()),
            'can_enable' => ! $enabled && $module->isAvailable() && $missing === [],
            'can_disable' => $enabled && $dependents === [],
            'blocked_reason' => match (true) {
                ! $module->isAvailable() => __('modules.coming_soon'),
                ! $enabled && $missing !== [] => __('modules.validation.missing_dependencies', [
                    'module' => $module->label(),
                    'dependencies' => implode(', ', array_map(fn (Module $m) => $m->label(), $missing)),
                ]),
                $enabled && $dependents !== [] => __('modules.validation.required_by', [
                    'module' => $module->label(),
                    'dependents' => implode(', ', array_map(fn (Module $m) => $m->label(), $dependents)),
                ]),
                default => null,
            },
        ];
    }
}
