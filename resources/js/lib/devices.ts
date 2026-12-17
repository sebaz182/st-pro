/** Shared helpers of the device screens. */

/** Digits of a text (an IMEI can be typed with spaces or dashes). */
export function digitsOf(value: string): string {
    return value.replace(/\D/g, '');
}

/** Luhn check of an IMEI (15 digits). */
export function imeiChecksumOk(digits: string): boolean {
    if (!/^\d{15}$/.test(digits)) {
        return false;
    }

    let sum = 0;

    for (let index = 0; index < 15; index++) {
        let digit = Number(digits[14 - index]);

        if (index % 2 === 1) {
            digit *= 2;

            if (digit > 9) {
                digit -= 9;
            }
        }

        sum += digit;
    }

    return sum % 10 === 0;
}

export type ImeiState = 'empty' | 'short' | 'valid' | 'checksum' | 'long' | 'letters';

/** Visual state of an IMEI being typed (the server validates again). */
export function imeiState(value: string): { state: ImeiState; count: number } {
    const text = value.trim();
    const digits = digitsOf(text);

    if (text === '') {
        return { state: 'empty', count: 0 };
    }

    if (/[^\d\s.-]/.test(text)) {
        return { state: 'letters', count: digits.length };
    }

    if (digits.length < 15) {
        return { state: 'short', count: digits.length };
    }

    if (digits.length > 15) {
        return { state: 'long', count: digits.length };
    }

    return { state: imeiChecksumOk(digits) ? 'valid' : 'checksum', count: 15 };
}

/** Lowercase without accents, to search in a list. */
export function normalizeText(value: string): string {
    return value
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();
}
