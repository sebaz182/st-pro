<?php

/*
 * Architecture rules from CLAUDE.md and docs/proyecto.md (sections 1.3 and 2):
 * authorization checks permissions through Policies, never role names.
 */

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * PHP files under app/<dir>, relative to app/.
 *
 * @return array<string, string> relative path => contents
 */
function appSources(string $dir = ''): array
{
    $root = realpath(__DIR__.'/../../app');
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir, FilesystemIterator::SKIP_DOTS));
    $sources = [];

    foreach ($files as $file) {
        if ($file->getExtension() === 'php') {
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            $sources[$relative] = file_get_contents($file->getPathname());
        }
    }

    ksort($sources);

    return $sources;
}

arch('no quedan funciones de depuración')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r'])
    ->not->toBeUsed();

arch('los enums son enums')
    ->expect('App\Enums')
    ->toBeEnums();

arch('las policies se llaman <Entidad>Policy')
    ->expect('App\Policies')
    ->toBeClasses()
    ->toHaveSuffix('Policy');

arch('los controladores extienden el Controller base y se llaman <Entidad>Controller')
    ->expect('App\Http\Controllers')
    ->toExtend(Controller::class)
    ->toHaveSuffix('Controller')
    ->ignoring(Controller::class);

arch('la validación vive en Form Requests')
    ->expect('App\Http\Requests')
    ->classes()
    ->toExtend(FormRequest::class);

arch('los Form Requests se llaman <Accion><Entidad>Request')
    ->expect('App\Http\Requests')
    ->classes()
    ->toHaveSuffix('Request');

arch('no se usa Gate::before para saltear las Policies')
    ->expect('App')
    ->not->toUse(Gate::class)
    ->ignoring('App\Providers');

test('Gate::before solo existe en AppServiceProvider (niega módulos apagados y delega en spatie)', function () {
    $users = array_keys(array_filter(
        [...appSources('Policies'), ...appSources('Http'), ...appSources('Providers'), ...appSources('Models')],
        fn (string $code) => str_contains($code, 'Gate::before'),
    ));

    expect($users)->toBe(['Providers/AppServiceProvider.php']);
});

test('ni Policies, ni controladores, ni requests, ni middleware chequean nombres de roles', function () {
    $sources = [...appSources('Policies'), ...appSources('Http'), ...appSources('Providers')];
    $pattern = '/->(hasRole|hasAnyRole|hasAllRoles|hasExactRoles|getRoleNames)\s*\(|Role::ADMIN|[\'"]admin[\'"]|[\'"]role(_or_permission)?:/';

    $offenders = array_keys(array_filter($sources, fn (string $code) => preg_match($pattern, $code) === 1));

    expect($sources)->not->toBeEmpty()
        ->and($offenders)->toBe([]);
});

test('la clave del rol Administrador solo se usa para el invariante del último administrador y la recuperación de acceso', function () {
    $offenders = array_keys(array_filter(
        appSources(),
        fn (string $code) => preg_match('/Role::ADMIN|->admin\(\)|[\'"]admin[\'"]/', $code) === 1,
    ));

    expect($offenders)->toBe([
        'Actions/Security/RecoverAdminAccess.php',
        'Actions/Security/SyncUserRoles.php',
        'Enums/DefaultRole.php',
        'Models/User.php',
    ]);
});

test('las policies autorizan con el catálogo de permisos', function () {
    // Policies over the user's own data, without permission by design.
    $ownDataPolicies = [];
    // Policies that delegate in the Policy of the parent model (which checks the permissions).
    $delegatingPolicies = ['Policies/DocumentPolicy.php', 'Policies/QuotePolicy.php'];

    foreach (appSources('Policies') as $file => $code) {
        if (in_array(str_replace('\\', '/', $file), $ownDataPolicies, true)) {
            expect($code)->not->toContain('hasRole')->not->toContain('PermissionName::');

            continue;
        }

        if (in_array(str_replace('\\', '/', $file), $delegatingPolicies, true)) {
            expect($code)->not->toContain('hasRole')->toContain("->can('view'");

            continue;
        }

        expect(str_contains($code, 'PermissionName::'))->toBeTrue("{$file} no usa PermissionName");
    }
});
