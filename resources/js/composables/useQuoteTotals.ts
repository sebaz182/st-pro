import { toCents } from '@/lib/quotes';
import type { QuoteFormLine, QuoteTotalsData, VatMode } from '@/types';
import { computed, toValue, type ComputedRef, type MaybeRefOrGetter } from 'vue';

/** round-half-up of numerator / denominator (both positive). */
function divideRounded(numerator: bigint, denominator: bigint): bigint {
    return (numerator * 2n + denominator) / (denominator * 2n);
}

/**
 * Totals of a quote while it is being typed: the same rules as the server
 * (QuoteCalculator) in cents with BigInt, never floats. It is only a preview:
 * what is saved is what the server calculates.
 */
export function useQuoteTotals(
    lines: MaybeRefOrGetter<QuoteFormLine[]>,
    vatMode: MaybeRefOrGetter<VatMode>,
    vatRate: MaybeRefOrGetter<string>,
    deductionAmount: MaybeRefOrGetter<string | number>,
): ComputedRef<QuoteTotalsData> {
    return computed(() => {
        let valid = true;

        const lineTotals = toValue(lines).map((line) => {
            const quantity = toCents(line.quantity);
            const price = toCents(line.unit_price);

            if (quantity === null || price === null) {
                valid = false;

                return null;
            }

            // quantity (x100) times price (x100) is x10000: back to cents.
            return divideRounded(quantity * price, 100n);
        });

        const subtotal = lineTotals.reduce<bigint>((sum, total) => sum + (total ?? 0n), 0n);

        let vat = 0n;

        if (toValue(vatMode) === 'itemized') {
            const rate = toCents(toValue(vatRate));

            if (rate === null) {
                valid = false;
            } else {
                // rate is x100 and it is a percentage: / 10000.
                vat = divideRounded(subtotal * rate, 10000n);
            }
        }

        const total = subtotal + vat;
        const deduction = toCents(toValue(deductionAmount)) ?? 0n;
        const due = total > deduction ? total - deduction : 0n;

        return { subtotal, vat, total, deduction, due, lineTotals, valid };
    });
}
