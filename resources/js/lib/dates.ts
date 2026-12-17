/**
 * Calendar dates without time, as used by the date fields: the backend works
 * with ISO "YYYY-MM-DD" and the user always reads and types "dd/mm/aaaa",
 * whatever the language of the browser.
 */

const ISO_PATTERN = /^(\d{4})-(\d{2})-(\d{2})$/;

function pad(value: number, length = 2): string {
    return String(value).padStart(length, '0');
}

function isRealDate(year: number, month: number, day: number): boolean {
    if (year < 1000 || year > 9999 || month < 1 || month > 12 || day < 1) {
        return false;
    }

    // Day 0 of the next month is the last day of this one (handles leap years).
    return day <= new Date(year, month, 0).getDate();
}

function toIso(year: number, month: number, day: number): string | null {
    return isRealDate(year, month, day) ? `${pad(year, 4)}-${pad(month)}-${pad(day)}` : null;
}

/** "2026-02-01" → [2026, 2, 1], or null when it is not a real ISO date. */
export function splitIsoDate(value: string | null | undefined): [number, number, number] | null {
    const match = value ? ISO_PATTERN.exec(value) : null;

    if (!match) {
        return null;
    }

    const parts: [number, number, number] = [Number(match[1]), Number(match[2]), Number(match[3])];

    return isRealDate(...parts) ? parts : null;
}

/** "2026-02-01" → "01/02/2026"; '' when empty or invalid. */
export function isoToDisplay(value: string | null | undefined): string {
    const parts = splitIsoDate(value);

    return parts ? `${pad(parts[2])}/${pad(parts[1])}/${pad(parts[0], 4)}` : '';
}

/**
 * What the user typed → ISO "YYYY-MM-DD", or null when it is not a real date.
 * Tolerant: "1/2/2026", "01-02-2026", "01.02.26" (years of two digits are
 * 20xx) and "01022026" all give "2026-02-01". Day first, always.
 */
export function displayToIso(text: string): string | null {
    const value = text.trim();
    let match = /^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4}|\d{2})$/.exec(value);

    if (!match) {
        match = /^(\d{2})(\d{2})(\d{4})$/.exec(value);
    }

    if (!match) {
        return null;
    }

    const year = match[3].length === 2 ? 2000 + Number(match[3]) : Number(match[3]);

    return toIso(year, Number(match[2]), Number(match[1]));
}

/** True when the text is a complete "dd/mm/aaaa" (as the mask leaves it). */
export function isCompleteDisplay(text: string): boolean {
    return /^\d{2}\/\d{2}\/\d{4}$/.test(text);
}

/**
 * Mask while typing digits: "0102" → "01/02", "01022026" → "01/02/2026".
 * Only when the text follows the "dd/mm/aaaa" layout (digits with the
 * slashes in their place), so a tolerant "1/2/2026" is left as typed.
 */
export function maskDisplay(text: string): string {
    if (!/^[\d/]*$/.test(text) || [...text].some((char, index) => char === '/' && index !== 2 && index !== 5)) {
        return text;
    }

    const digits = text.replace(/\//g, '').slice(0, 8);
    let masked = digits.slice(0, 2);

    if (digits.length > 2) {
        masked += `/${digits.slice(2, 4)}`;
    }

    if (digits.length > 4) {
        masked += `/${digits.slice(4)}`;
    }

    // Keep a slash the user just typed after the day or the month.
    if (text.endsWith('/') && (digits.length === 2 || digits.length === 4)) {
        masked += '/';
    }

    return masked;
}
