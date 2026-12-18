<?php

namespace App\Support;

use App\Enums\VatMode;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use RangeException;

/**
 * Pure calculation of a quote (docs/modulos/presupuestos.md 4.1): decimal
 * strings in and out, no floats, no database. One VAT rate per quote, applied
 * once over the subtotal so the total matches what is printed.
 */
final class QuoteCalculator
{
    /** Largest amount that fits a decimal(12,2) column. */
    private const MAX = '9999999999.99';

    /**
     * @param  list<array{quantity: string|int|float, unit_price: string|int|float}>  $lines
     * @return array{lines: list<string>, subtotal: string, vat_amount: string, total: string, deduction_amount: string, amount_due: string}
     *
     * @throws RangeException when an amount does not fit decimal(12,2)
     */
    public static function calculate(array $lines, VatMode $mode, ?string $vatRate = null, string $deduction = '0'): array
    {
        $lineTotals = [];
        $subtotal = BigDecimal::zero();

        foreach ($lines as $line) {
            $total = BigDecimal::of((string) $line['quantity'])
                ->multipliedBy(BigDecimal::of((string) $line['unit_price']))
                ->toScale(2, RoundingMode::HalfUp);
            self::guard($total);
            $lineTotals[] = (string) $total;
            $subtotal = $subtotal->plus($total);
        }

        $vat = $mode === VatMode::Itemized
            ? $subtotal->multipliedBy(BigDecimal::of($vatRate ?? '0'))->dividedBy(100, 2, RoundingMode::HalfUp)
            : BigDecimal::zero()->toScale(2);

        $subtotal = $subtotal->toScale(2);
        $total = $subtotal->plus($vat);
        self::guard($total);

        $deduction = BigDecimal::of($deduction)->toScale(2, RoundingMode::HalfUp);
        $due = $total->minus($deduction);

        if ($due->isNegative()) {
            $due = BigDecimal::zero()->toScale(2);
        }

        return [
            'lines' => $lineTotals,
            'subtotal' => (string) $subtotal,
            'vat_amount' => (string) $vat,
            'total' => (string) $total,
            'deduction_amount' => (string) $deduction,
            'amount_due' => (string) $due,
        ];
    }

    private static function guard(BigDecimal $amount): void
    {
        if ($amount->isGreaterThan(self::MAX)) {
            throw new RangeException('El monto no entra en decimal(12,2).');
        }
    }
}
