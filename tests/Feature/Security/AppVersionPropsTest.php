<?php

/*
 * Shared prop of the version: everyone sees it, nothing else of the build.
 */

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('el archivo VERSION define la versión', function () {
    expect(trim(file_get_contents(base_path('VERSION'))))->toMatch('/^\d+\.\d+\.\d+$/');
});

test('un usuario sin permisos ve la versión y nada más del build', function () {
    config(['app.version' => '0.1.0', 'app.build' => 'abc1234 2026-12-17']);

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('app', ['version' => '0.1.0']));
});

test('las props compartidas son solo las de la base', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(function (Assert $page) {
            $keys = collect($page->toArray()['props'])->keys()->sort()->values()->all();

            expect($keys)->toBe(['app', 'auth', 'brand', 'errors', 'flash', 'modules', 'name', 'theme']);
        });
});
