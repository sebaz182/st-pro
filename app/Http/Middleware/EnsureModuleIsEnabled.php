<?php

namespace App\Http\Middleware;

use App\Enums\Module;
use App\Support\Modules;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alias "module": `module:agenda` answers 404 while the module is off
 * (docs/proyecto.md 1.6). The data is untouched.
 */
class EnsureModuleIsEnabled
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        $enum = Module::tryFrom($module);

        abort_if($enum === null || ! Modules::enabled($enum), 404);

        return $next($request);
    }
}
