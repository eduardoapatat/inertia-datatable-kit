import type {
    DataTableColumn,
    DataTableFilterState,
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
