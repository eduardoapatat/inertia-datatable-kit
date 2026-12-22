import { router, usePage } from '@inertiajs/vue3';
import {
    columnFilteringFeature,
    columnVisibilityFeature,
    globalFilteringFeature,
    rowPaginationFeature,
    rowSelectionFeature,
    rowSortingFeature,
    tableFeatures,
    useTable,
} from '@tanstack/vue-table';
import type {
    ColumnDef,
    ColumnFiltersState,
    PaginationState,
    RowSelectionState,
    SortingState,
    Updater,
    ColumnVisibilityState,
} from '@tanstack/vue-table';
import { computed, onScopeDispose, ref, watch } from 'vue';
import type { ComputedRef, Ref } from 'vue';
import {
    queryFromState,
    readHidden,
    stateFromMeta,
    visibilityKey,
    withTableQuery,
    writeHidden,
} from '@/lib/data-table';
import type { DataTableState } from '@/lib/data-table';
import type {
    DataTableColumn,
    DataTableFilterState,
    DataTableMeta,
    DataTableResource,
    DataTableRow,
} from '@/types/data-table';

export const dataTableFeatures = tableFeatures({
    rowSortingFeature,
    columnFilteringFeature,
    globalFilteringFeature,
    rowPaginationFeature,
    columnVisibilityFeature,
    rowSelectionFeature,
});

export type DataTableFeatures = typeof dataTableFeatures;

declare module '@tanstack/vue-table' {
    interface ColumnMeta<TFeatures, TData, TValue> {
        /** The column as the server declared it in meta.columns. */
        column?: DataTableColumn;
    }

    interface TableMeta<TFeatures, TData> {
        /** The server's meta (page bounds, page size options), for the table's components. */
        server?: ComputedRef<DataTableMeta>;
        /** Clears the search and every filter in one visit. */
        resetFilters?: () => void;
        /** Whether a visit has been waiting for its response for a while. */
        loading?: Ref<boolean>;
    }
}

export interface UseDataTableOptions {
    /** The props to reload (Inertia's partial reloads): the table's prop. */
    only?: string[];
    /** The table's name() in PHP, when it has one. */
    name?: string;
    /** How long typing in the search or a text filter waits before a visit. */
    debounceMs?: number;
    /** The columns hidden until the user shows them; what the user chose last time wins. */
    hidden?: string[];
}

/**
 * A TanStack table over a DataTable prop: the server sorts, filters and paginates, and every
 * change becomes an Inertia visit with the new query string. What is typed shows at once and
 * is replaced by the server's state when its response arrives.
 */
export function useDataTable<TRow extends DataTableRow>(
    resource: () => DataTableResource<TRow>,
    options: UseDataTableOptions = {},
) {
    const page = usePage();
    const debounceMs = options.debounceMs ?? 300;
    const meta = computed(() => resource().meta);
    const server = computed(() => stateFromMeta(meta.value));

    // What the user changed and the server has not answered yet.
    const draftSearch = ref<string | null>(null);
    const draftFilters = ref<ColumnFiltersState | null>(null);
    const storageKey = visibilityKey(page.url, options.name);
    const columnVisibility = ref<ColumnVisibilityState>(
        readHidden(
            storage()?.getItem(storageKey) ?? null,
            meta.value.columns.map((column) => column.id),
        ) ??
            Object.fromEntries((options.hidden ?? []).map((id) => [id, false])),
    );
    const rowSelection = ref<RowSelectionState>({});
    const loading = ref(false);
    let pageSizeChosen = false;
    let timer: ReturnType<typeof setTimeout> | undefined;
    let slow: ReturnType<typeof setTimeout> | undefined;

    watch(meta, () => {
        draftSearch.value = null;
        draftFilters.value = null;
    });

    // Only rows on the page stay selected, so an action never reaches one nobody sees.
    watch(
        () => resource().data,
        (rows) => {
            const ids = rows.map(rowId);

            rowSelection.value = Object.fromEntries(
                Object.entries(rowSelection.value).filter(([id]) =>
                    ids.includes(id),
                ),
            );
        },
    );

    onScopeDispose(() => {
        clearTimeout(timer);
        clearTimeout(slow);
    });

    const columns = computed<ColumnDef<DataTableFeatures, TRow, unknown>[]>(
        () =>
            meta.value.columns.map((column) => ({
                id: column.id,
                // Ids of relation columns hold a dot: read the key as it is, not as a path.
                accessorFn: (row: TRow) => row[column.id],
                header: column.label,
                enableSorting: column.sortable,
                enableColumnFilter: column.filterable,
                enableGlobalFilter: column.searchable,
                meta: { column },
            })),
    );

    const sorting = computed<SortingState>(() => server.value.sorting);
    const pagination = computed<PaginationState>(() => server.value.pagination);
    const columnFilters = computed<ColumnFiltersState>(
        () => draftFilters.value ?? server.value.columnFilters,
    );
    const globalFilter = computed<string>(
        () => draftSearch.value ?? server.value.globalFilter,
    );

    function rowId(row: TRow): string {
        return String(row[meta.value.row_key]);
    }

    function current(): DataTableState {
        return {
            sorting: sorting.value,
            pagination: pagination.value,
            globalFilter: globalFilter.value,
            columnFilters:
                columnFilters.value as DataTableState['columnFilters'],
        };
    }

    function visit(state: DataTableState) {
        clearTimeout(timer);
        const pairs = queryFromState(state, meta.value.columns, {
            name: options.name,
            keepPageSize: pageSizeChosen || hasPageSize(page.url, options.name),
        });

        router.get(
            withTableQuery(page.url, pairs, options.name),
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                ...(options.only ? { only: options.only } : {}),
                // A quick response shows no loading state, so the rows do not flicker.
                onStart: () => {
                    clearTimeout(slow);
                    slow = setTimeout(() => (loading.value = true), 200);
                },
                onFinish: () => {
                    clearTimeout(slow);
                    loading.value = false;
                },
            },
        );
    }

    function later(state: () => DataTableState) {
        clearTimeout(timer);
        timer = setTimeout(() => visit(state()), debounceMs);
    }

    const firstPage = () => ({ ...pagination.value, pageIndex: 0 });

    /** Clears the search and every filter in one visit (two resets would make two). */
    function resetFilters() {
        draftSearch.value = '';
        draftFilters.value = [];
        visit({ ...current(), pagination: firstPage() });
    }

    const table = useTable({
        features: dataTableFeatures,
        columns,
        data: computed(() => resource().data),
        getRowId: rowId,
        rowCount: computed(() => meta.value.total),
        // A ref inside a plain object: components read it reactively, without a new options object.
        meta: { server: meta, resetFilters, loading },
        manualPagination: true,
        manualSorting: true,
        manualFiltering: true,
        state: computed(() => ({
            sorting: sorting.value,
            pagination: pagination.value,
            columnFilters: columnFilters.value,
            globalFilter: globalFilter.value,
            columnVisibility: columnVisibility.value,
            rowSelection: rowSelection.value,
        })),
        onSortingChange: (updater: Updater<SortingState>) => {
            visit({
                ...current(),
                sorting: resolve(updater, sorting.value),
                pagination: firstPage(),
            });
        },
        onPaginationChange: (updater: Updater<PaginationState>) => {
            const next = resolve(updater, pagination.value);

            if (next.pageSize !== pagination.value.pageSize) {
                pageSizeChosen = true;
                next.pageIndex = 0;
            }

            visit({ ...current(), pagination: next });
        },
        onGlobalFilterChange: (updater: Updater<unknown>) => {
            const next = resolve(updater, globalFilter.value);

            draftSearch.value = typeof next === 'string' ? next : '';

            const state = () => ({ ...current(), pagination: firstPage() });

            if (draftSearch.value.trim() === '') {
                visit(state());
            } else {
                later(state);
            }
        },
        onColumnFiltersChange: (updater: Updater<ColumnFiltersState>) => {
            const before = columnFilters.value;
            const next = resolve(updater, before);

            draftFilters.value = next;

            const state = () => ({ ...current(), pagination: firstPage() });

            if (typing(before, next, meta.value.columns)) {
                later(state);
            } else {
                visit(state());
            }
        },
        onColumnVisibilityChange: (updater: Updater<ColumnVisibilityState>) => {
            columnVisibility.value = resolve(updater, columnVisibility.value);
            storage()?.setItem(storageKey, writeHidden(columnVisibility.value));
        },
        onRowSelectionChange: (updater: Updater<RowSelectionState>) => {
            rowSelection.value = resolve(updater, rowSelection.value);
        },
    });

    return { table, meta, resetFilters, loading };
}

function resolve<T>(updater: Updater<T>, previous: T): T {
    return typeof updater === 'function'
        ? (updater as (old: T) => T)(previous)
        : updater;
}

function hasPageSize(url: string, name?: string): boolean {
    const search = url.split('?', 2)[1] ?? '';

    return new URLSearchParams(search).has(
        name ? `${name}_per_page` : 'per_page',
    );
}

/** Whether the change only writes into a text filter or a number range, which wait for the typing to stop. */
function typing(
    before: ColumnFiltersState,
    next: ColumnFiltersState,
    columns: DataTableColumn[],
): boolean {
    const changed = columns.filter((column) => {
        const a = before.find(({ id }) => id === column.id)?.value;
        const b = next.find(({ id }) => id === column.id)?.value;

        return JSON.stringify(a) !== JSON.stringify(b);
    });

    return (
        changed.length > 0 &&
        changed.every((column) => {
            const value = next.find(({ id }) => id === column.id)?.value as
                | DataTableFilterState
                | undefined;
            const previous = before.find(({ id }) => id === column.id)
                ?.value as DataTableFilterState | undefined;

            // Choosing to keep the rows without a value is a click, not typing.
            if (previous?.empty !== value?.empty) {
                return false;
            }

            // A number range is typed too, one digit at a time.
            return (
                (column.type === 'text' &&
                    typeof value?.value === 'string' &&
                    value.value.trim() !== '') ||
                (column.type === 'number' &&
                    Array.isArray(value?.value) &&
                    value.value.some((bound) => bound !== null))
            );
        })
    );
}

// The browser's localStorage; none on the server, and none when the browser refuses it.
function storage(): Storage | undefined {
    try {
        return typeof localStorage === 'undefined' ? undefined : localStorage;
    } catch {
        return undefined;
    }
}
