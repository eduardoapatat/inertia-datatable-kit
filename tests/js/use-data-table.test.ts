import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { nextTick, ref } from 'vue';
import { useDataTable } from '@/composables/useDataTable';
import type { DataTableResource } from '@/types/data-table';

const inertia = vi.hoisted(() => ({
    get: vi.fn(),
    url: '/products',
}));

vi.mock('@inertiajs/vue3', () => ({
    router: { get: inertia.get },
    usePage: () => ({ url: inertia.url }),
}));

function resource(
    meta: Partial<DataTableResource['meta']> = {},
): DataTableResource {
    return {
        data: [
            { id: 1, name: 'Mesa', 'category.name': 'Muebles', price: 100 },
            { id: 2, name: 'Silla', 'category.name': null, price: 40 },
        ],
        links: { first: null, last: null, prev: null, next: null },
        meta: {
            current_page: 1,
            last_page: 5,
            per_page: 10,
            total: 42,
            from: 1,
            to: 10,
            path: 'http://localhost/products',
            per_page_options: [10, 20],
            max_sorts: 3,
            timezone: 'America/Santiago',
            sort: [],
            filters: [],
            search: '',
            row_key: 'id',
            columns: [
                {
                    id: 'name',
                    type: 'text',
                    label: 'Name',
                    sortable: true,
                    searchable: true,
                    filterable: true,
                },
                {
                    id: 'category.name',
                    type: 'text',
                    label: 'Category',
                    sortable: false,
                    searchable: false,
                    filterable: false,
                },
                {
                    id: 'price',
                    type: 'number',
                    label: 'Price',
                    sortable: true,
                    searchable: false,
                    filterable: true,
                },
                {
                    id: 'status',
                    type: 'option',
                    label: 'Status',
                    sortable: false,
                    searchable: false,
                    filterable: true,
                    options: [{ value: 'draft', label: 'Draft' }],
                },
            ],
            facets: {},
            ...meta,
        },
    };
}

const visit = {
    preserveState: true,
    preserveScroll: true,
    replace: true,
    only: ['products'],
    onStart: expect.any(Function),
    onFinish: expect.any(Function),
};

beforeEach(() => {
    vi.useFakeTimers();
    inertia.get.mockClear();
    inertia.url = '/products';
});

afterEach(() => {
    vi.useRealTimers();
});

describe('useDataTable', () => {
    it('selects rows without a visit, by their key', async () => {
        const { table } = useDataTable(() => resource(), {
            only: ['products'],
        });

        table.getRowModel().rows[1].toggleSelected(true);
        await nextTick();

        expect(table.getSelectedRowIds()).toEqual(['2']);
        expect(inertia.get).not.toHaveBeenCalled();
    });

    it('forgets the selected rows that new data does not bring', async () => {
        const products = ref(resource());
        const { table } = useDataTable(() => products.value, {
            only: ['products'],
        });
        const [first, second] = resource().data;

        table.toggleAllPageRowsSelected(true);

        products.value = { ...resource(), data: [second] };
        await nextTick();
        expect(table.getSelectedRowIds()).toEqual(['2']);

        products.value = { ...resource(), data: [second, first] };
        await nextTick();
        expect(table.getSelectedRowIds()).toEqual(['2']);
    });

    it('builds the columns from meta and reads ids with dots', () => {
        const { table } = useDataTable(() => resource(), {
            only: ['products'],
        });

        expect(table.getAllLeafColumns().map((column) => column.id)).toEqual([
            'name',
            'category.name',
            'price',
            'status',
        ]);
        expect(table.getRowModel().rows[0].getValue('category.name')).toBe(
            'Muebles',
        );
        expect(table.getColumn('category.name')?.getCanSort()).toBe(false);
        expect(table.getColumn('price')?.getCanSort()).toBe(true);
        expect(table.getColumn('category.name')?.getCanFilter()).toBe(false);
    });

    it('takes its state from meta', () => {
        const { table } = useDataTable(
            () =>
                resource({
                    current_page: 3,
                    sort: [{ id: 'price', desc: true }],
                    filters: [{ id: 'status', value: ['draft'] }],
                    search: 'me',
                }),
            { only: ['products'] },
        );

        expect(table.atoms.pagination.get()).toEqual({
            pageIndex: 2,
            pageSize: 10,
        });
        expect(table.atoms.sorting.get()).toEqual([
            { id: 'price', desc: true },
        ]);
        expect(table.getColumn('status')?.getFilterValue()).toEqual({
            value: ['draft'],
        });
        expect(table.atoms.globalFilter.get()).toBe('me');
        expect(table.getPageCount()).toBe(5);
    });

    it('sorts from the first page, keeping the other parameters', () => {
        inertia.url = '/products?page=3&tab=2';
        const { table } = useDataTable(() => resource({ current_page: 3 }), {
            only: ['products'],
        });

        table.setSorting([{ id: 'price', desc: true }]);

        expect(inertia.get).toHaveBeenCalledOnce();
        expect(inertia.get).toHaveBeenCalledWith(
            '/products?tab=2&sort=-price',
            {},
            visit,
        );
    });

    it('changes page keeping the sort and filters', () => {
        const { table } = useDataTable(
            () =>
                resource({
                    sort: [{ id: 'price', desc: false }],
                    filters: [{ id: 'status', value: ['draft'] }],
                }),
            { only: ['products'] },
        );

        table.setPageIndex(1);

        expect(inertia.get).toHaveBeenCalledWith(
            '/products?page=2&sort=price&filter[status][]=draft',
            {},
            visit,
        );
    });

    it('keeps a chosen page size from then on, from the first page', () => {
        const { table } = useDataTable(() => resource({ current_page: 3 }), {
            only: ['products'],
        });

        table.setPageSize(20);

        expect(inertia.get).toHaveBeenLastCalledWith(
            '/products?per_page=20',
            {},
            visit,
        );
    });

    it('keeps the page size the URL already had', () => {
        inertia.url = '/products?per_page=10';
        const { table } = useDataTable(() => resource(), {
            only: ['products'],
        });

        table.setPageIndex(1);

        expect(inertia.get).toHaveBeenCalledWith(
            '/products?page=2&per_page=10',
            {},
            visit,
        );
    });

    it('waits for the typing to stop before searching', async () => {
        const { table } = useDataTable(() => resource({ current_page: 2 }), {
            only: ['products'],
        });

        table.setGlobalFilter('m');
        table.setGlobalFilter('me');
        await nextTick();

        expect(table.atoms.globalFilter.get()).toBe('me');
        expect(inertia.get).not.toHaveBeenCalled();

        vi.advanceTimersByTime(300);

        expect(inertia.get).toHaveBeenCalledOnce();
        expect(inertia.get).toHaveBeenCalledWith(
            '/products?search=me',
            {},
            visit,
        );
    });

    it('clears the search at once', () => {
        const { table } = useDataTable(() => resource({ search: 'me' }), {
            only: ['products'],
        });

        table.setGlobalFilter('');

        expect(inertia.get).toHaveBeenCalledWith('/products', {}, visit);
    });

    it('waits on text filters but not on the others', () => {
        const { table } = useDataTable(() => resource(), {
            only: ['products'],
        });

        table.getColumn('name')?.setFilterValue({ value: 'me' });
        expect(inertia.get).not.toHaveBeenCalled();

        table.getColumn('status')?.setFilterValue({ value: ['draft'] });
        expect(inertia.get).toHaveBeenCalledOnce();
        expect(inertia.get).toHaveBeenCalledWith(
            '/products?filter[name]=me&filter[status][]=draft',
            {},
            visit,
        );

        vi.advanceTimersByTime(300);
        expect(inertia.get).toHaveBeenCalledOnce();
    });

    it('waits on a number range while it is typed, and drops it at once', () => {
        const { table } = useDataTable(
            () => resource({ filters: [{ id: 'price', value: [10, null] }] }),
            { only: ['products'] },
        );

        table.getColumn('price')?.setFilterValue({ value: [10, 5] });
        table.getColumn('price')?.setFilterValue({ value: [10, 50] });
        expect(inertia.get).not.toHaveBeenCalled();

        vi.advanceTimersByTime(300);
        expect(inertia.get).toHaveBeenCalledOnce();
        expect(inertia.get).toHaveBeenLastCalledWith(
            '/products?filter[price][gte]=10&filter[price][lte]=50',
            {},
            visit,
        );

        table.getColumn('price')?.setFilterValue(undefined);
        expect(inertia.get).toHaveBeenCalledTimes(2);
        expect(inertia.get).toHaveBeenLastCalledWith('/products', {}, visit);

        // A range without bounds is no range: it visits at once too.
        table.getColumn('price')?.setFilterValue({ value: [5, null] });
        vi.advanceTimersByTime(300);
        table.getColumn('price')?.setFilterValue({ value: [null, null] });
        expect(inertia.get).toHaveBeenCalledTimes(4);
        expect(inertia.get).toHaveBeenLastCalledWith('/products', {}, visit);
    });

    it('visits at once when only the rows without a value change, even next to a typed range', () => {
        const { table } = useDataTable(
            () => resource({ filters: [{ id: 'price', value: [10, 50] }] }),
            { only: ['products'] },
        );

        table
            .getColumn('price')
            ?.setFilterValue({ value: [10, 50], empty: true });

        expect(inertia.get).toHaveBeenCalledOnce();
        expect(inertia.get).toHaveBeenLastCalledWith(
            '/products?filter[price][gte]=10&filter[price][lte]=50&filter[price][empty]=true',
            {},
            visit,
        );
    });

    describe('remembering hidden columns', () => {
        let stored: Map<string, string>;

        beforeEach(() => {
            stored = new Map();
            vi.stubGlobal('localStorage', {
                getItem: (key: string) => stored.get(key) ?? null,
                setItem: (key: string, value: string) => stored.set(key, value),
                removeItem: (key: string) => stored.delete(key),
            });
        });

        afterEach(() => {
            vi.unstubAllGlobals();
        });

        it('hides the columns asked for until the user changes them', () => {
            const { table } = useDataTable(() => resource(), {
                hidden: ['price'],
            });

            expect(table.getColumn('price')?.getIsVisible()).toBe(false);
            expect(table.getColumn('name')?.getIsVisible()).toBe(true);
        });

        it('prefers what the user chose last time', () => {
            stored.set('datatable:/products:table:hidden', '["name"]');

            const { table } = useDataTable(() => resource(), {
                hidden: ['price'],
            });

            expect(table.getColumn('name')?.getIsVisible()).toBe(false);
            expect(table.getColumn('price')?.getIsVisible()).toBe(true);
        });

        it('saves each change, per page and table, without a visit', async () => {
            inertia.url = '/products?page=3';

            const { table } = useDataTable(() => resource(), { name: 'inv' });

            table.getColumn('price')?.toggleVisibility(false);
            await nextTick();

            expect(stored.get('datatable:/products:inv:hidden')).toBe(
                '["price"]',
            );
            expect(stored.has('datatable:/products:table:hidden')).toBe(false);
            expect(inertia.get).not.toHaveBeenCalled();

            table.getColumn('price')?.toggleVisibility(true);
            await nextTick();

            expect(stored.get('datatable:/products:inv:hidden')).toBe('[]');
        });

        it('starts from what was asked when the stored value is broken', () => {
            stored.set('datatable:/products:table:hidden', '{oops');

            const { table } = useDataTable(() => resource(), {
                hidden: ['price'],
            });

            expect(table.getColumn('price')?.getIsVisible()).toBe(false);
        });
    });

    it('says it is loading once a visit takes longer than 200 ms', () => {
        const { table, loading } = useDataTable(() => resource(), {
            only: ['products'],
        });

        table.setPageIndex(1);
        const options = inertia.get.mock.calls[0][2];

        expect(loading.value).toBe(false);
        expect(table.options.meta?.loading?.value).toBe(false);

        options.onStart();
        vi.advanceTimersByTime(199);
        expect(loading.value).toBe(false);

        vi.advanceTimersByTime(1);
        expect(loading.value).toBe(true);
        expect(table.options.meta?.loading?.value).toBe(true);

        options.onFinish();
        expect(loading.value).toBe(false);
    });

    it('never says it is loading for a visit that ends quickly', () => {
        const { table, loading } = useDataTable(() => resource(), {
            only: ['products'],
        });

        table.setPageIndex(1);
        const options = inertia.get.mock.calls[0][2];

        options.onStart();
        vi.advanceTimersByTime(150);
        options.onFinish();
        vi.advanceTimersByTime(1000);

        expect(loading.value).toBe(false);
    });

    it('hides columns without a visit, and without storage on the server', async () => {
        const { table } = useDataTable(() => resource(), {
            only: ['products'],
        });

        table.getColumn('price')?.toggleVisibility(false);
        await nextTick();

        expect(table.getColumn('price')?.getIsVisible()).toBe(false);
        expect(inertia.get).not.toHaveBeenCalled();
    });

    it('follows the next response and drops what was typed', async () => {
        const current = ref(resource());
        const { table } = useDataTable(() => current.value, {
            only: ['products'],
        });

        table.setGlobalFilter('me');
        current.value = resource({ search: 'mesa' });
        await nextTick();

        expect(table.atoms.globalFilter.get()).toBe('mesa');
        expect(table.getRowModel().rows).toHaveLength(2);
    });

    it('prefixes the parameters of a named table', () => {
        inertia.url = '/products?page=4&inv_page=2';
        const { table } = useDataTable(() => resource({ current_page: 2 }), {
            name: 'inv',
        });

        table.setSorting([{ id: 'name', desc: false }]);

        expect(inertia.get).toHaveBeenCalledWith(
            '/products?page=4&inv_sort=name',
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: expect.any(Function),
                onFinish: expect.any(Function),
            },
        );
    });

    it('clears the search and every filter in one visit', () => {
        inertia.url =
            '/products?tab=2&page=2&sort=price&search=me&filter[status][]=draft';
        const products = resource({
            current_page: 2,
            sort: [{ id: 'price', desc: false }],
            search: 'me',
            filters: [{ id: 'status', value: ['draft'] }],
        });
        const { table, resetFilters } = useDataTable(() => products, {
            only: ['products'],
        });

        // A search still waiting for the typing to stop is dropped too.
        table.setGlobalFilter('mesa');
        resetFilters();
        vi.runAllTimers();

        expect(inertia.get).toHaveBeenCalledTimes(1);
        expect(inertia.get).toHaveBeenCalledWith(
            '/products?tab=2&sort=price',
            {},
            visit,
        );
        expect(table.options.meta?.resetFilters).toBe(resetFilters);
    });
});
