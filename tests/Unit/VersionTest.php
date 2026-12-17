<?php

use Tests\TestCase;

uses(TestCase::class);

test('la versión sale del archivo VERSION y el CHANGELOG tiene su sección', function () {
    $version = trim((string) file_get_contents(base_path('VERSION')));

    expect($version)->toMatch('/^\d+\.\d+\.\d+$/')
        ->and(config('app.version'))->toBe($version)
        ->and(file_get_contents(base_path('CHANGELOG.md')))->toContain("## [{$version}]")->toContain('## [0.1.0]');
});
