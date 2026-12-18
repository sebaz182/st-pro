<?php

use App\Enums\VatMode;
use App\Support\QuoteCalculator;

test('IVA discriminado 21 % redondea una sola vez sobre el subtotal', function () {
    $result = QuoteCalculator::calculate([
        ['quantity' => '1', 'unit_price' => '10000.00'],
        ['quantity' => '2', 'unit_price' => '1234.56'],
    ], VatMode::Itemized, '21.00');

    expect($result['lines'])->toBe(['10000.00', '2469.12'])
        ->and($result['subtotal'])->toBe('12469.12')
        ->and($result['vat_amount'])->toBe('2618.52')
        ->and($result['total'])->toBe('15087.64')
        ->and($result['amount_due'])->toBe('15087.64');
});

test('con IVA incluido el total es el subtotal y no hay IVA', function () {
    $result = QuoteCalculator::calculate([['quantity' => '1', 'unit_price' => '3000']], VatMode::Included, '21.00', '5000');

    expect($result['vat_amount'])->toBe('0.00')->and($result['total'])->toBe('3000.00')
        ->and($result['deduction_amount'])->toBe('5000.00')->and($result['amount_due'])->toBe('0.00');
});

test('la deducción mayor al total deja el saldo en cero y la menor lo reduce', function () {
    $lines = [['quantity' => '1', 'unit_price' => '8000']];

    expect(QuoteCalculator::calculate($lines, VatMode::Included, null, '2000')['amount_due'])->toBe('6000.00')
        ->and(QuoteCalculator::calculate($lines, VatMode::Included, null, '9000')['amount_due'])->toBe('0.00');
});

test('redondea medio hacia arriba por línea', function () {
    $result = QuoteCalculator::calculate([['quantity' => '1.5', 'unit_price' => '333.33']], VatMode::Included);

    expect($result['lines'])->toBe(['500.00'])->and($result['total'])->toBe('500.00');
});

test('IVA 10,5 y 27 y un presupuesto sin cargo', function () {
    expect(QuoteCalculator::calculate([['quantity' => '1', 'unit_price' => '1000']], VatMode::Itemized, '10.50')['vat_amount'])->toBe('105.00')
        ->and(QuoteCalculator::calculate([['quantity' => '1', 'unit_price' => '1000']], VatMode::Itemized, '27')['total'])->toBe('1270.00')
        ->and(QuoteCalculator::calculate([['quantity' => '1', 'unit_price' => '0']], VatMode::Itemized, '21')['total'])->toBe('0.00');
});

test('los límites de decimal(12,2) lanzan RangeException', function () {
    QuoteCalculator::calculate([['quantity' => '9999.99', 'unit_price' => '99999999.99']], VatMode::Included);
})->throws(RangeException::class);

test('un total con IVA que no entra lanza RangeException', function () {
    QuoteCalculator::calculate([
        ['quantity' => '100', 'unit_price' => '99999999.99'],
    ], VatMode::Itemized, '27');
})->throws(RangeException::class);

test('el máximo exacto entra', function () {
    $result = QuoteCalculator::calculate([['quantity' => '1', 'unit_price' => '9999999999.99']], VatMode::Included);

    expect($result['total'])->toBe('9999999999.99');
});
