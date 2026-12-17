<?php

use App\Support\ThemePalette;
use Tests\TestCase;

uses(TestCase::class);

/**
 * "H S% L%" -> contrast against another variable, computed from the printed (rounded) values.
 */
function themeContrast(array $variables, string $foreground, string $background): float
{
    $parse = fn (string $value): array => array_map('floatval', explode(' ', str_replace('%', '', $value)));

    return ThemePalette::contrast($parse($variables[$foreground]), $parse($variables[$background]));
}

const PAIRS = [
    ['--foreground', '--background'],
    ['--card-foreground', '--card'],
    ['--popover-foreground', '--popover'],
    ['--primary-foreground', '--primary'],
    ['--secondary-foreground', '--secondary'],
    ['--accent-foreground', '--accent'],
    ['--muted-foreground', '--muted'],
    ['--destructive-foreground', '--destructive'],
    ['--sidebar-foreground', '--sidebar-background'],
    ['--sidebar-primary-foreground', '--sidebar-primary'],
    ['--sidebar-accent-foreground', '--sidebar-accent'],
];

function themeOf(string $color, string $base = 'light'): array
{
    return ['base' => $base, 'primary' => $color, 'secondary' => $color, 'background' => $color, 'card' => $color, 'sidebar' => $color, 'sidebar_active' => $color];
}

test('genera el juego completo de variables de app.css', function () {
    $variables = ThemePalette::variables(ThemePalette::PRESETS['technical_blue']);

    expect(array_keys($variables))->toEqualCanonicalizing([
        '--background', '--foreground', '--card', '--card-foreground', '--popover', '--popover-foreground',
        '--primary', '--primary-foreground', '--secondary', '--secondary-foreground', '--muted', '--muted-foreground',
        '--accent', '--accent-foreground', '--destructive', '--destructive-foreground', '--border', '--input', '--ring',
        '--sidebar-background', '--sidebar-foreground', '--sidebar-primary', '--sidebar-primary-foreground',
        '--sidebar-accent', '--sidebar-accent-foreground', '--sidebar-border', '--sidebar-ring',
    ]);

    foreach ($variables as $name => $value) {
        expect($value)->toMatch('/^\d+(\.\d)? \d+(\.\d)?% \d+(\.\d)?%$/', "{$name} no tiene formato H S% L%");
    }
});

test('el texto sobre cada fondo llega a 4.5:1 con colores extremos', function (string $color, string $base) {
    $variables = ThemePalette::variables(themeOf($color, $base));

    foreach (PAIRS as [$foreground, $background]) {
        expect(themeContrast($variables, $foreground, $background))
            ->toBeGreaterThanOrEqual(4.5, "{$foreground} sobre {$background} con {$color}");
    }
})->with([
    'blanco' => ['#ffffff', 'light'],
    'negro' => ['#000000', 'dark'],
    'amarillo claro' => ['#ffff99', 'light'],
    'amarillo fuerte' => ['#ffee00', 'light'],
    'azul marino' => ['#000080', 'dark'],
    'gris medio' => ['#777777', 'light'],
    'gris medio oscuro' => ['#767676', 'dark'],
]);

test('el texto llega a 4.5:1 en toda la escala de grises', function () {
    foreach (range(0, 255, 5) as $level) {
        $hex = sprintf('#%02x%02x%02x', $level, $level, $level);
        $variables = ThemePalette::variables(themeOf($hex));

        foreach (PAIRS as [$foreground, $background]) {
            expect(themeContrast($variables, $foreground, $background))->toBeGreaterThanOrEqual(4.45, "{$foreground} sobre {$background} con {$hex}");
        }
    }
});

test('el color principal y el de error se separan del fondo hasta 3:1', function (string $color) {
    $variables = ThemePalette::variables(themeOf($color));

    expect(themeContrast($variables, '--primary', '--background'))->toBeGreaterThanOrEqual(2.95)
        ->and(themeContrast($variables, '--destructive', '--background'))->toBeGreaterThanOrEqual(2.95)
        ->and(themeContrast($variables, '--sidebar-primary', '--sidebar-background'))->toBeGreaterThanOrEqual(2.95);
})->with(['#ffffff', '#000000', '#ffff99', '#1d4ed8']);

test('un tema bien armado no tiene advertencias', function (string $preset) {
    expect(ThemePalette::warnings(ThemePalette::PRESETS[$preset]))->toBe([]);
})->with(array_keys(ThemePalette::PRESETS));

test('avisa cuando el menú activo no se distingue del menú', function () {
    $warnings = ThemePalette::warnings([...ThemePalette::PRESETS['technical_blue'], 'sidebar_active' => ThemePalette::PRESETS['technical_blue']['sidebar']]);

    expect(collect($warnings)->pluck('code')->all())->toContain('sidebar_active')
        ->and(collect($warnings)->firstWhere('code', 'sidebar_active')['message'])->toContain('menú lateral');
});

test('normalize completa con neutros lo que falta o es inválido y pasa a minúsculas', function () {
    $theme = ThemePalette::normalize(['base' => 'dark', 'primary' => '#FF0000', 'secondary' => 'rojo', 'card' => 'javascript:1']);

    expect($theme['base'])->toBe('dark')
        ->and($theme['primary'])->toBe('#ff0000')
        ->and($theme['secondary'])->toBe('#27272a')
        ->and($theme['card'])->toBe('#171717')
        ->and(array_keys($theme))->toBe(['base', ...ThemePalette::COLOR_KEYS]);

    expect(ThemePalette::normalize(['base' => 'azul'])['base'])->toBe('light');
});

test('las paletas sugeridas tienen etiqueta y son válidas', function () {
    $presets = ThemePalette::presets();

    expect($presets)->toHaveCount(5)
        ->and(collect($presets)->pluck('label')->all())->toBe(['Azul técnico', 'Verde', 'Naranja', 'Grafito', 'Bordó'])
        ->and(ThemePalette::suggestedBrandColors())->not->toBeEmpty();

    foreach ($presets as $preset) {
        expect(ThemePalette::normalize($preset['theme']))->toBe($preset['theme']);
    }
});
