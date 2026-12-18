<?php

use App\Support\PickupCode;
use App\Support\PublicToken;

test('el token público tiene 43 caracteres base64url y su hash es el SHA-256', function () {
    $generated = PublicToken::generate();

    expect($generated['token'])->toMatch('/\A[A-Za-z0-9_-]{43}\z/')
        ->and($generated['hash'])->toBe(hash('sha256', $generated['token']))
        ->and(PublicToken::isWellFormed($generated['token']))->toBeTrue()
        ->and(PublicToken::isWellFormed($generated['token'].'x'))->toBeFalse()
        ->and(PublicToken::isWellFormed('corto'))->toBeFalse()
        ->and(PublicToken::generate()['token'])->not->toBe($generated['token']);
});

test('el código de retiro tiene 6 caracteres sin 0, O, 1 ni I', function () {
    foreach (range(1, 200) as $ignored) {
        expect(PickupCode::generate())->toMatch('/\A[A-HJ-NP-Z2-9]{6}\z/');
    }
});
