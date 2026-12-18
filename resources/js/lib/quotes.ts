import type { QuoteStatus } from '@/types';

type Variant = 'default' | 'secondary' | 'outline' | 'success' | 'warning' | 'muted' | 'destructive';

/** Badge variant of each state of a quote. */
export function quoteStatusVariant(status: QuoteStatus, expired = false): Variant {
    if (status === 'sent' && expired) {
        return 'destructive';
    }

    switch (status) {
        case 'draft':
            return 'secondary';
        case 'sent':
            return 'warning';
        case 'accepted':
            return 'success';
        case 'rejected':
        case 'expired':
            return 'destructive';
        default:
            return 'muted';
    }
}

const AMOUNT = /^\d+(\.\d{1,2})?$/;

/** "1.234,5" or "1234.5" as "1234.5" (the server only accepts a decimal point); other text is kept as typed. */
export function normalizeAmount(text: string): string {
    const value = text.trim().replace(/\s/g, '');

    if (/^\d{1,3}(\.\d{3})+(,\d+)?$/.test(value)) {
        return value.replace(/\./g, '').replace(',', '.');
    }

    return value.replace(',', '.');
}

/** Cents of an amount with up to two decimals ("12.5" -> 1250n), or null when it is not a valid amount. */
export function toCents(text: string | number | null | undefined): bigint | null {
    const value = normalizeAmount(String(text ?? ''));

    if (!AMOUNT.test(value)) {
        return null;
    }

    const [whole, fraction = ''] = value.split('.');

    return BigInt(whole) * 100n + BigInt(fraction.padEnd(2, '0'));
}

const integerFormatter = new Intl.NumberFormat('es-AR', { maximumFractionDigits: 0 });

/** "$ 12.469,12" from cents. */
export function formatCents(cents: bigint): string {
    const negative = cents < 0n;
    const abs = negative ? -cents : cents;
    const whole = integerFormatter.format(abs / 100n);
    const fraction = String(abs % 100n).padStart(2, '0');

    return `${negative ? '-' : ''}$ ${whole},${fraction}`;
}

/** "$ 12.469,12" from the decimal string the server sends. */
export function formatMoney(amount: string | number | null | undefined): string {
    const cents = toCents(amount);

    return cents === null ? '-' : formatCents(cents);
}

/** "1,5" from "1.50" (no useless zeros). */
export function formatQuantity(quantity: string | number): string {
    const cents = toCents(quantity);

    if (cents === null) {
        return String(quantity);
    }

    const whole = cents / 100n;
    const fraction = String(cents % 100n)
        .padStart(2, '0')
        .replace(/0+$/, '');

    return fraction === '' ? integerFormatter.format(whole) : `${integerFormatter.format(whole)},${fraction}`;
}

/** "21,5 %" from "21.50". */
export function formatRate(rate: string | number | null | undefined): string {
    const value = Number(rate);

    return Number.isFinite(value) ? `${new Intl.NumberFormat('es-AR', { maximumFractionDigits: 2 }).format(value)} %` : '';
}

/** "1.50" as "1.5" and "10000.00" as "10000": what an input shows. */
export function plainAmount(amount: string | number | null | undefined): string {
    const value = String(amount ?? '');

    return value.includes('.') ? value.replace(/0+$/, '').replace(/\.$/, '') : value;
}
