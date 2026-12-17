<?php

use App\Support\BrandColor;
use Tests\TestCase;

uses(TestCase::class);

/**
 * Contrast of an "H S% L%" variable against an RGB background.
 */
function contrastOfVar(string $hsl, array $background): float
{
    [$h, $s, $l] = array_map('floatval', explode(' ', str_replace('%', '', $hsl)));
    $s /= 100;
    $l /= 100;
    $c = (1 - abs(2 * $l - 1)) * $s;
    $x = $c * (1 - abs(fmod($h / 60, 2) - 1));
    $m = $l - $c / 2;
    [$r, $g, $b] = match (true) {
        $h < 60 => [$c, $x, 0], $h < 120 => [$x, $c, 0], $h < 180 => [0, $c, $x],
        $h < 240 => [0, $x, $c], $h < 300 => [$x, 0, $c], default => [$c, 0, $x],
    };

    return BrandColor::contrast([(int) round(($r + $m) * 255), (int) round(($g + $m) * 255), (int) round(($b + $m) * 255)], $background);
}

test('BrandColor oscurece un amarillo claro en modo claro hasta 3:1', function () {
    $theme = BrandColor::fromHex('#ffee00');

    expect($theme['light'])->toHaveKeys(['--primary', '--primary-foreground', '--ring', '--sidebar-primary', '--sidebar-primary-foreground', '--sidebar-ring'])
        ->and(contrastOfVar($theme['light']['--primary'], [255, 255, 255]))->toBeGreaterThanOrEqual(2.95);

    [, , $lightness] = array_map('floatval', explode(' ', str_replace('%', '', $theme['light']['--primary'])));

    // #ffee00 has a lightness of 50%: it was darkened.
    expect($lightness)->toBeLessThan(50.0);
});

test('BrandColor aclara un azul marino en modo oscuro hasta 3:1', function () {
    $theme = BrandColor::fromHex('#000080');

    expect(contrastOfVar($theme['dark']['--primary'], [10, 10, 10]))->toBeGreaterThanOrEqual(2.95);
});

test('BrandColor con blanco y negro llega a 3:1 en el modo que corresponde', function () {
    $white = BrandColor::fromHex('#ffffff');
    $black = BrandColor::fromHex('#000000');

    expect(contrastOfVar($white['light']['--primary'], [255, 255, 255]))->toBeGreaterThanOrEqual(2.95)
        ->and(contrastOfVar($black['dark']['--primary'], [10, 10, 10]))->toBeGreaterThanOrEqual(2.95);
});

test('BrandColor elige el texto con mejor contraste y devuelve null sin color', function () {
    $theme = BrandColor::fromHex('#1d4ed8');

    expect($theme['light']['--primary-foreground'])->toBe('0 0% 100%')
        ->and(BrandColor::fromHex(null))->toBeNull()
        ->and(BrandColor::fromHex('rojo'))->toBeNull()
        ->and(BrandColor::fromHex('red;}body{display:none'))->toBeNull()
        ->and(BrandColor::mailButton('#1d4ed8'))->toBe(['background' => '#1d4ed8', 'text' => '#ffffff'])
        ->and(BrandColor::mailButton(null))->toBeNull();
});

test('BrandColor::contrast va de 1 a 21', function () {
    expect(BrandColor::contrast([255, 255, 255], [255, 255, 255]))->toBe(1.0)
        ->and(round(BrandColor::contrast([255, 255, 255], [0, 0, 0])))->toBe(21.0);
});
