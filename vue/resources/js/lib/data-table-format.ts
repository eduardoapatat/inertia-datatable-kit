import type { DataTableColumn } from '@/types/data-table';

/** What a cell shows by default: text, a list (to-many columns), a boolean, or nothing. */
export type DataTableDisplay = string | string[] | boolean | null;

/** The page's language (Laravel writes app.locale in <html lang>), else the browser's. */
export function defaultLocale(): string | undefined {
    if (typeof document === 'undefined') {
        return undefined;
    }

    return document.documentElement.lang || undefined;
}

/** A server value as its column shows it by default. */
export function formatCell(
    column: DataTableColumn,
    value: unknown,
    locale: string | undefined = defaultLocale(),
    timeZone?: string,
): DataTableDisplay {
    if (Array.isArray(value)) {
        const items = value
            .map((item) => formatScalar(column, item, locale, timeZone))
            .filter((item): item is string => typeof item === 'string');

        return items.length > 0 ? items : null;
    }

    return formatScalar(column, value, locale, timeZone);
}

function formatScalar(
    column: DataTableColumn,
    value: unknown,
    locale: string | undefined,
    timeZone: string | undefined,
): string | boolean | null {
    // The server only sends scalars (and lists of them); anything else shows as empty.
    if (
        (typeof value !== 'string' &&
            typeof value !== 'number' &&
            typeof value !== 'boolean') ||
        value === ''
    ) {
        return null;
    }

    switch (column.type) {
        case 'boolean':
            return Boolean(value);
        case 'number':
            return typeof value === 'number'
                ? new Intl.NumberFormat(locale).format(value)
                : String(value);
        case 'option': {
            const option = column.options.find((item) => item.value === value);

            return option ? option.label : String(value);
        }
        case 'date':
            return formatDate(String(value), locale);
        case 'datetime':
            return formatDateTime(String(value), locale, timeZone);
        default:
            return String(value);
    }
}

/** A day is a calendar day, not an instant: it is shown in UTC so no time zone moves it. */
function formatDate(value: string, locale: string | undefined): string {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);

    if (!match) {
        return value;
    }

    const day = new Date(
        Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3])),
    );

    return new Intl.DateTimeFormat(locale, {
        dateStyle: 'medium',
        timeZone: 'UTC',
    }).format(day);
}

/** An instant, shown in the given time zone (the table's), else in the browser's. */
function formatDateTime(
    value: string,
    locale: string | undefined,
    timeZone: string | undefined,
): string {
    const instant = new Date(value);

    if (Number.isNaN(instant.getTime())) {
        return value;
    }

    const options: Intl.DateTimeFormatOptions = {
        dateStyle: 'medium',
        timeStyle: 'short',
    };

    try {
        return new Intl.DateTimeFormat(locale, { ...options, timeZone }).format(
            instant,
        );
    } catch {
        // A zone the browser does not know: Intl throws a RangeError.
        return new Intl.DateTimeFormat(locale, options).format(instant);
    }
}
