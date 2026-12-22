import { CalendarDate } from '@internationalized/date';
import type { DateValue } from '@internationalized/date';
import type {
    DataTableColumn,
    DataTableFacet,
    DataTableFilterState,
    DataTableOptionValue,
    DataTableMeta,
    DataTableRange,
    DataTableSortItem,
} from '@/types/data-table';

/** The part of a TanStack table's state that the server decides. */
export interface DataTableState {
    sorting: DataTableSortItem[];
    columnFilters: { id: string; value: DataTableFilterState }[];
    globalFilter: string;
    pagination: { pageIndex: number; pageSize: number };
}

export type QueryPair = [string, string];

export interface QueryOptions {
    /** The table's name() in PHP, which prefixes its parameters. */
    name?: string;
    /** Write per_page even when it is the table's default. */
    keepPageSize?: boolean;
}

/** The state the server echoed, in TanStack's shapes. */
export function stateFromMeta(
    meta: Pick<
        DataTableMeta,
        'current_page' | 'per_page' | 'sort' | 'filters' | 'search'
    >,
): DataTableState {
    return {
        sorting: meta.sort.map(({ id, desc }) => ({ id, desc })),
        columnFilters: meta.filters.map(({ id, ...filter }) => ({
            id,
            value: filter,
        })),
        globalFilter: meta.search,
        pagination: {
            pageIndex: meta.current_page - 1,
            pageSize: meta.per_page,
        },
    };
}

/**
 * The query string that asks the server for a state, as [key, value] pairs in the kit's
 * contract: page, per_page, sort=-price,name, search, filter[col]… Defaults are left out.
 */
export function queryFromState(
    state: DataTableState,
    columns: DataTableColumn[],
    options: QueryOptions = {},
): QueryPair[] {
    const key = (name: string) =>
        options.name ? `${options.name}_${name}` : name;
    const pairs: QueryPair[] = [];

    if (state.pagination.pageIndex > 0) {
        pairs.push([key('page'), String(state.pagination.pageIndex + 1)]);
    }

    if (options.keepPageSize) {
        pairs.push([key('per_page'), String(state.pagination.pageSize)]);
    }

    if (state.sorting.length > 0) {
        pairs.push([
            key('sort'),
            state.sorting
                .map(({ id, desc }) => (desc ? `-${id}` : id))
                .join(','),
        ]);
    }

    const search = state.globalFilter.trim();

    if (search !== '') {
        pairs.push([key('search'), search]);
    }

    // In the order of the columns, as the server echoes them.
    for (const column of columns) {
        const filter = state.columnFilters.find(({ id }) => id === column.id);

        if (filter) {
            pairs.push(
                ...filterPairs(
                    column,
                    filter.value,
                    key(`filter[${column.id}]`),
                ),
            );
        }
    }

    return pairs;
}

function filterPairs(
    column: DataTableColumn,
    filter: DataTableFilterState,
    key: string,
): QueryPair[] {
    const pairs: QueryPair[] = [];
    const { value } = filter;

    switch (column.type) {
        case 'text':
            if (typeof value === 'string' && value.trim() !== '') {
                pairs.push([key, value.trim()]);
            }
            break;
        case 'boolean':
            if (typeof value === 'boolean') {
                pairs.push([key, String(value)]);
            }
            break;
        case 'option':
            if (Array.isArray(value)) {
                for (const option of value) {
                    if (option !== null) {
                        pairs.push([`${key}[]`, String(option)]);
                    }
                }
            }
            break;
        case 'number':
        case 'date':
        case 'datetime':
            if (Array.isArray(value)) {
                const [from, to] = value as DataTableRange<number | string>;

                if (from !== null && from !== undefined) {
                    pairs.push([`${key}[gte]`, plain(from)]);
                }

                if (to !== null && to !== undefined) {
                    pairs.push([`${key}[lte]`, plain(to)]);
                }
            }
            break;
    }

    if (filter.empty !== undefined) {
        pairs.push([`${key}[empty]`, String(filter.empty)]);
    }

    return pairs;
}

/** A number as plain digits: the server takes no exponent (1e-7). */
function plain(value: number | string): string {
    if (typeof value === 'string') {
        return value;
    }

    return value.toLocaleString('en-US', {
        useGrouping: false,
        maximumFractionDigits: 20,
    });
}

/**
 * Pairs as a query string, with brackets and commas left readable (sort=-price,name). A comma
 * never splits a value: lists repeat their key (filter[status][]=a,b is the one value "a,b").
 */
export function queryString(pairs: QueryPair[]): string {
    const encode = (text: string) =>
        encodeURIComponent(text)
            .replace(/%5B/g, '[')
            .replace(/%5D/g, ']')
            .replace(/%2C/g, ',');

    return pairs
        .map(([key, value]) => `${encode(key)}=${encode(value)}`)
        .join('&');
}

/**
 * The URL with the table's parameters replaced by the new pairs: other parameters on the page
 * (another table's, a tab) stay.
 */
export function withTableQuery(
    url: string,
    pairs: QueryPair[],
    name?: string,
): string {
    const [path, search = ''] = url.split('?', 2);
    const prefix = name ? `${name}_` : '';
    const own = new RegExp(
        `^${prefix.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}(page|per_page|sort|search|filter(\\[.*)?)$`,
    );
    const kept = [...new URLSearchParams(search)].filter(
        ([key]) => !own.test(key),
    );
    const query = queryString([...kept, ...pairs]);

    return query === '' ? path : `${path}?${query}`;
}

/**
 * The sort after choosing a direction in a column's header: the column goes first, ahead of
 * the earlier sorts, and choosing its active direction again removes it.
 */
export function sortBy(
    sorting: DataTableSortItem[],
    id: string,
    desc: boolean,
): DataTableSortItem[] {
    const others = sorting.filter((item) => item.id !== id);
    const active = sorting.some((item) => item.id === id && item.desc === desc);

    return active ? others : [{ id, desc }, ...others];
}

/** Tells the developer, in development only, why a component of the table renders nothing. */
export function warnDataTable(message: string): void {
    if (import.meta.env.DEV) {
        console.warn(`[DataTable] ${message}`);
    }
}

/** The sort with the first sortable column not in use added at the end, ascending, up to max. */
export function addSort(
    sorting: DataTableSortItem[],
    sortable: string[],
    max: number,
): DataTableSortItem[] {
    const id = sortable.find((column) =>
        sorting.every((item) => item.id !== column),
    );

    return id === undefined || sorting.length >= max
        ? sorting
        : [...sorting, { id, desc: false }];
}

/** The sort with one entry changed in its place; a column never appears twice. */
export function updateSort(
    sorting: DataTableSortItem[],
    id: string,
    changes: Partial<DataTableSortItem>,
): DataTableSortItem[] {
    const next = sorting.map((item) =>
        item.id === id ? { ...item, ...changes } : item,
    );
    const target = changes.id ?? id;

    return next.filter(
        (item, index) =>
            item.id !== target ||
            index === sorting.findIndex((old) => old.id === id),
    );
}

/** The sort without one column. */
export function removeSort(
    sorting: DataTableSortItem[],
    id: string,
): DataTableSortItem[] {
    return sorting.filter((item) => item.id !== id);
}

/** One line of a faceted filter. `count` comes only from a faceted column. */
export interface DataTableFacetChoice {
    /** "v:<value>" for a value, "empty" for the rows without one. */
    key: string;
    label: string;
    count?: number;
}

const EMPTY_CHOICE = 'empty';

// The values a faceted filter offers, in declared order: an option column's options, or Yes and No.
function facetValues(
    column: DataTableColumn,
): { key: string; label: string; value: DataTableOptionValue | boolean }[] {
    const values: { label: string; value: DataTableOptionValue | boolean }[] =
        column.type === 'option'
            ? column.options
            : column.type === 'boolean'
              ? [
                    { value: true, label: 'Yes' },
                    { value: false, label: 'No' },
                ]
              : [];

    return values.map((item) => ({ ...item, key: `v:${String(item.value)}` }));
}

/** The lines of a faceted filter: each value, then "No value" when some row has none or it is selected. */
export function facetChoices(
    column: DataTableColumn,
    facet: DataTableFacet | undefined,
    filter: DataTableFilterState | undefined,
): DataTableFacetChoice[] {
    const counts = Array.isArray(facet) ? facet : undefined;
    const counted = (
        choice: { key: string; label: string },
        value: DataTableOptionValue | boolean | null,
    ): DataTableFacetChoice =>
        counts
            ? {
                  ...choice,
                  count:
                      counts.find((item) => item.value === value)?.count ?? 0,
              }
            : choice;

    const choices = facetValues(column).map(({ key, label, value }) =>
        counted({ key, label }, value),
    );
    const empty = counted({ key: EMPTY_CHOICE, label: 'No value' }, null);

    return (empty.count ?? 0) > 0 || filter?.empty === true
        ? [...choices, empty]
        : choices;
}

/** The keys a filter checks, in the order of the lines. */
export function selectedChoices(
    column: DataTableColumn,
    filter: DataTableFilterState | undefined,
): string[] {
    if (!filter) {
        return [];
    }

    const { value } = filter;
    // empty=false alone keeps every row with a value: all of them checked.
    const checked = facetValues(column).filter((item) =>
        value === null
            ? filter.empty === false
            : Array.isArray(value)
              ? (value as unknown[]).includes(item.value)
              : value === item.value,
    );
    const keys = checked.map((item) => item.key);

    return filter.empty === true ? [...keys, EMPTY_CHOICE] : keys;
}

/** The filter that checking these keys asks for; undefined for no filter. */
export function filterFromChoices(
    column: DataTableColumn,
    checked: string[],
): DataTableFilterState | undefined {
    const values = facetValues(column)
        .filter((item) => checked.includes(item.key))
        .map((item) => item.value);
    const empty = checked.includes(EMPTY_CHOICE);

    if (column.type === 'boolean' && values.length === 2) {
        // Yes and No are every row with a value; with No value too, every row.
        return empty ? undefined : { value: null, empty: false };
    }

    if (values.length === 0) {
        return empty ? { value: null, empty: true } : undefined;
    }

    const value =
        column.type === 'boolean'
            ? (values[0] as boolean)
            : (values as DataTableOptionValue[]);

    return empty ? { value, empty: true } : { value };
}

/** A number filter's two inputs as a range: an empty or invalid one is an open bound. */
export function rangeFromInputs(
    min: string,
    max: string,
): DataTableRange<number> | null {
    const bound = (text: string): number | null => {
        const number = text.trim() === '' ? NaN : Number(text);

        return Number.isFinite(number) ? number : null;
    };
    const from = bound(min);
    const to = bound(max);

    if (from === null && to === null) {
        return null;
    }

    return from !== null && to !== null && from > to ? [to, from] : [from, to];
}

/**
 * A range filter with its rows without a value kept or not: on, they join its range (or are all
 * it keeps); off, the range stays alone, and no range leaves no filter.
 */
export function withEmptyRows(
    filter: DataTableFilterState | undefined,
    on: boolean,
): DataTableFilterState | undefined {
    const value = filter?.value ?? null;

    if (on) {
        return { value, empty: true };
    }

    return value === null ? undefined : { value };
}

/** A range filter's button text with "No value" after the range, when it keeps those rows. */
export function withNoValue(text: string, empty: boolean | undefined): string {
    if (empty !== true) {
        return text;
    }

    return text === '' ? 'No value' : `${text}, No value`;
}

/** The rows without a value a range facet counts; undefined without one. */
export function emptyCount(
    facet: DataTableFacet | undefined,
): number | undefined {
    return facet && !Array.isArray(facet) ? facet.empty : undefined;
}

/** A number range as its filter button shows it: "10 – 50", "≥ 10" or "≤ 50". */
export function rangeLabel(
    range: DataTableRange<number>,
    locale: string | undefined,
): string {
    const format = new Intl.NumberFormat(locale);
    const [from, to] = range;

    if (from !== null && to !== null) {
        return `${format.format(from)} – ${format.format(to)}`;
    }

    if (from !== null) {
        return `≥ ${format.format(from)}`;
    }

    return to !== null ? `≤ ${format.format(to)}` : '';
}

/** The two ends a range calendar holds; one of them is missing while a range is being chosen. */
export interface DataTableCalendarRange {
    start: DateValue | undefined;
    end: DateValue | undefined;
}

// A real day written as YYYY-MM-DD, as a calendar date.
function calendarDay(text: unknown): CalendarDate | undefined {
    const match =
        typeof text === 'string'
            ? /^(\d{4})-(\d{2})-(\d{2})$/.exec(text)
            : null;

    if (!match) {
        return undefined;
    }

    const [year, month, day] = match.slice(1).map(Number);
    const date = new Date(Date.UTC(year, month - 1, day));

    // Date.UTC rolls 2026-02-30 over to March: such a day does not exist.
    date.setUTCFullYear(year);

    return date.getUTCMonth() === month - 1 && date.getUTCDate() === day
        ? new CalendarDate(year, month, day)
        : undefined;
}

/** The days a date filter holds, as the range its calendar shows. */
export function calendarRange(value: unknown): DataTableCalendarRange {
    const [from, to] = Array.isArray(value) ? (value as unknown[]) : [];

    return { start: calendarDay(from), end: calendarDay(to) };
}

/**
 * The days a calendar range filters by, null for none; "incomplete" while only its start is
 * chosen, which filters nothing yet.
 */
export function daysFromCalendar(
    range: DataTableCalendarRange | undefined,
): [string, string] | null | 'incomplete' {
    const day = (value: DateValue) =>
        new CalendarDate(value.year, value.month, value.day).toString();

    if (!range?.start && !range?.end) {
        return null;
    }

    return range.start && range.end
        ? [day(range.start), day(range.end)]
        : 'incomplete';
}

/** A range of days as its filter button shows it, in UTC so that no time zone moves a day. */
export function dayRangeLabel(
    range: DataTableRange<string>,
    locale: string | undefined,
): string {
    const format = (text: string) => {
        const day = calendarDay(text);

        return day
            ? new Intl.DateTimeFormat(locale, {
                  dateStyle: 'medium',
                  timeZone: 'UTC',
              }).format(day.toDate('UTC'))
            : text;
    };
    const [from, to] = range;

    if (from !== null && to !== null) {
        return `${format(from)} – ${format(to)}`;
    }

    if (from !== null) {
        return `≥ ${format(from)}`;
    }

    return to !== null ? `≤ ${format(to)}` : '';
}

/** Where a table's hidden columns are remembered: per page (without its query) and table. */
export function visibilityKey(url: string, name: string | undefined): string {
    return `datatable:${url.split('?')[0]}:${name ?? 'table'}:hidden`;
}

/** The hidden columns as stored: a JSON list of their ids. */
export function writeHidden(state: Record<string, boolean>): string {
    return JSON.stringify(
        Object.keys(state).filter((id) => state[id] === false),
    );
}

/**
 * The visibility a stored value asks for, with only the columns the table still has; null when
 * there is none or it is not a list of ids (written by something else, or by hand).
 */
export function readHidden(
    text: string | null,
    columnIds: string[],
): Record<string, boolean> | null {
    let value: unknown;

    try {
        value = JSON.parse(text ?? '');
    } catch {
        return null;
    }

    if (!Array.isArray(value) || !value.every((id) => typeof id === 'string')) {
        return null;
    }

    return Object.fromEntries(
        (value as string[])
            .filter((id) => columnIds.includes(id))
            .map((id) => [id, false]),
    );
}
