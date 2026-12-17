const LOCALE = 'es-AR';

const dateTimeFormatter = new Intl.DateTimeFormat(LOCALE, { dateStyle: 'short', timeStyle: 'short' });
const dateFormatter = new Intl.DateTimeFormat(LOCALE, { dateStyle: 'medium' });

function parse(value: string | null | undefined): Date | null {
    if (!value) {
        return null;
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? null : date;
}

/** "17/11/26, 14:30" in the browser time zone, or null. */
export function formatDateTime(value: string | null | undefined): string | null {
    const date = parse(value);

    return date ? dateTimeFormatter.format(date) : null;
}

/** "17 nov 2026", or null. */
export function formatDate(value: string | null | undefined): string | null {
    const date = parse(value);

    return date ? dateFormatter.format(date) : null;
}

/** Looks like an ISO 8601 date-time (as sent by the backend). */
export function isIsoDateTime(value: unknown): value is string {
    return typeof value === 'string' && /^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/.test(value);
}

const numberFormatter = new Intl.NumberFormat(LOCALE, { maximumFractionDigits: 1 });

/** "850 KB", "2,4 MB" (binary units, as the upload limit). */
export function formatFileSize(bytes: number | null | undefined): string {
    if (bytes === null || bytes === undefined || bytes < 0) {
        return '';
    }

    if (bytes < 1024) {
        return `${bytes} B`;
    }

    if (bytes < 1024 * 1024) {
        return `${numberFormatter.format(bytes / 1024)} KB`;
    }

    return `${numberFormatter.format(bytes / (1024 * 1024))} MB`;
}

const integerFormatter = new Intl.NumberFormat(LOCALE, { maximumFractionDigits: 0 });
const percentFormatter = new Intl.NumberFormat(LOCALE, { style: 'percent', minimumFractionDigits: 1, maximumFractionDigits: 1 });

/** "1.284" */
export function formatInteger(value: number): string {
    return integerFormatter.format(value);
}

/** "46,2 %" (always one decimal, so a column aligns) from a ratio between 0 and 1. */
export function formatPercent(ratio: number): string {
    return percentFormatter.format(ratio);
}

const dayFormatter = new Intl.DateTimeFormat(LOCALE, { day: '2-digit', month: '2-digit', year: 'numeric' });

/**
 * "31/12/2026" from a calendar date "2026-12-31" (as sent by the backend for
 * dates without time). Parsed as a local date, so the time zone of the
 * browser never moves it to the day before. Null when empty or invalid.
 */
export function formatDay(value: string | null | undefined): string | null {
    const match = value ? /^(\d{4})-(\d{2})-(\d{2})/.exec(value) : null;

    if (!match) {
        return null;
    }

    const date = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));

    return Number.isNaN(date.getTime()) ? null : dayFormatter.format(date);
}
