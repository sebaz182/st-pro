<?php

use App\Rules\Cuit;

test('Cuit valida casos conocidos', function (string $value, bool $valid) {
    expect(Cuit::isValid($value))->toBe($valid);
})->with([
    'válido persona' => ['20111111112', true],
    'válido empresa' => ['30500010912', true],
    'dígito verificador incorrecto' => ['20111111113', false],
    'prefijo inválido' => ['11111111112', false],
    '10 dígitos' => ['2011111111', false],
    'con letras' => ['2011111111a', false],
]);
