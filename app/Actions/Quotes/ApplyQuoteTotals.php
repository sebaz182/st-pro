<?php

namespace App\Actions\Quotes;

use App\Models\Quote;
use App\Support\QuoteCalculator;
use Illuminate\Validation\ValidationException;
use RangeException;

/**
 * Recalculates the amounts of a quote (and the total of each line) from its
 * lines, VAT mode and deduction, in the server (docs 4.1). Whatever the browser
 * sent is ignored. Call it inside the transaction that saves the quote.
 */
class ApplyQuoteTotals
{
    public function handle(Quote $quote, string $deduction): Quote
    {
        $lines = $quote->lines()->get();

        try {
            $result = QuoteCalculator::calculate(
                $lines->map(fn ($line) => ['quantity' => $line->quantity, 'unit_price' => $line->unit_price])->all(),
                $quote->vat_mode,
                $quote->vat_rate,
                $deduction,
            );
        } catch (RangeException) {
            throw ValidationException::withMessages(['lines' => __('quotes.validation.total_too_big')]);
        }

        foreach ($lines as $i => $line) {
            if ($line->line_total !== $result['lines'][$i]) {
                $line->forceFill(['line_total' => $result['lines'][$i]])->save();
            }
        }

        $quote->forceFill([
            'subtotal' => $result['subtotal'],
            'vat_amount' => $result['vat_amount'],
            'total' => $result['total'],
            'deduction_amount' => $result['deduction_amount'],
            'amount_due' => $result['amount_due'],
        ])->save();

        return $quote;
    }
}
