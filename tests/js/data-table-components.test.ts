// @vitest-environment happy-dom
import type { VueTable } from '@tanstack/vue-table';
import { enableAutoUnmount, mount } from '@vue/test-utils';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { defineComponent, h, nextTick, ref } from 'vue';
import DataTable from '@/components/data-table/DataTable.vue';
import DataTableColumnHeader from '@/components/data-table/DataTableColumnHeader.vue';
import DataTableDateFilter from '@/components/data-table/DataTableDateFilter.vue';
import DataTableFacetedFilter from '@/components/data-table/DataTableFacetedFilter.vue';
import DataTableRangeFilter from '@/components/data-table/DataTableRangeFilter.vue';
import DataTableSearch from '@/components/data-table/DataTableSearch.vue';
import DataTableSortMenu from '@/components/data-table/DataTableSortMenu.vue';
import DataTableTextFilter from '@/components/data-table/DataTableTextFilter.vue';
import DataTableToolbar from '@/components/data-table/DataTableToolbar.vue';
import DataTableViewOptions from '@/components/data-table/DataTableViewOptions.vue';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { useDataTable } from '@/composables/useDataTable';
import type { DataTableFeatures } from '@/composables/useDataTable';
import type { DataTableResource, DataTableRow } from '@/types/data-table';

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
    data: DataTableRow[] = [
        {
            id: 1,
            name: 'Mesa de roble',
            'category.name': 'Muebles',
            price: 1234.5,
            featured: true,
            status: 'draft',
            'tags.name': ['sale', 'eco'],
            released_on: '2026-12-17',
        },
        {
            id: 2,
            name: 'Silla',
            'category.name': null,
            price: null,
            featured: false,
            status: 'active',
            'tags.name': [],
            released_on: null,
        },
    ],
): DataTableResource {
    const column = { sortable: false, searchable: false, filterable: false };

    return {
        data,
        links: { first: null, last: null, prev: null, next: null },
        meta: {
            current_page: 1,
            last_page: 5,
            per_page: 10,
            total: 42,
            from: 1,
            to: 10,
            path: 'http://localhost/products',
            per_page_options: [10, 20, 50],
            max_sorts: 3,
            timezone: 'America/Santiago',
            sort: [],
            filters: [],
            search: '',
            row_key: 'id',
            columns: [
                { ...column, id: 'name', type: 'text', label: 'Name' },
                {
                    ...column,
                    id: 'category.name',
                    type: 'text',
                    label: 'Category',
                },
                { ...column, id: 'price', type: 'number', label: 'Price' },
                {
                    ...column,
                    id: 'featured',
                    type: 'boolean',
                    label: 'Featured',
                },
                {
                    ...column,
                    id: 'status',
                    type: 'option',
                    label: 'Status',
                    options: [
                        { value: 'draft', label: 'Draft' },
                        { value: 'active', label: 'Active' },
                    ],
                },
                {
                    ...column,
                    id: 'tags.name',
                    type: 'option',
                    label: 'Tags',
                    multiple: true,
                    options: [
                        { value: 'sale', label: 'Sale' },
                        { value: 'eco', label: 'Eco' },
                    ],
                },
                {
                    ...column,
                    id: 'released_on',
                    type: 'date',
                    label: 'Released',
                },
            ],
            facets: {},
            ...meta,
        },
    };
}

function render(
    products: DataTableResource = resource(),
    slots: Record<string, (props: Record<string, unknown>) => unknown> = {},
) {
    const captured: { table?: VueTable<DataTableFeatures, DataTableRow> } = {};

    const Page = defineComponent({
        setup() {
            const api = useDataTable(() => products, { only: ['products'] });
            captured.table = api.table;

            return () => h(DataTable, { table: api.table }, slots);
        },
    });

    const wrapper = mount(Page, { attachTo: document.body });

    return { wrapper, table: captured.table! };
}

const texts = (wrapper: ReturnType<typeof mount>, selector: string) =>
    wrapper.findAll(selector).map((node) => node.text());

// Each test's components go away with it: a menu left open would catch the next test's clicks.
enableAutoUnmount(afterEach);

beforeEach(() => {
    // Hidden columns are remembered in localStorage: each test starts with none.
    localStorage.clear();
    inertia.get.mockClear();
    inertia.url = '/products';
    document.documentElement.lang = 'en-US';
    document.body.innerHTML = '';
});

describe('DataTable', () => {
    it('shows a header per column and a cell per column in each row', () => {
        const { wrapper } = render();

        expect(texts(wrapper, 'thead th')).toEqual([
            'Name',
            'Category',
            'Price',
            'Featured',
            'Status',
            'Tags',
            'Released',
        ]);
        expect(wrapper.findAll('tbody tr')).toHaveLength(2);
        expect(wrapper.findAll('tbody tr')[0].findAll('td')).toHaveLength(7);
    });

    it('formats each cell by its type', () => {
        const { wrapper } = render();
        const [first, second] = wrapper
            .findAll('tbody tr')
            .map((row) => row.findAll('td').map((cell) => cell.text()));

        expect(first).toEqual([
            'Mesa de roble',
            'Muebles',
            '1,234.5',
            'Yes',
            'Draft',
            'SaleEco',
            'Dec 17, 2026',
        ]);
        expect(second).toEqual(['Silla', '', '', 'No', 'Active', '', '']);
        expect(
            wrapper
                .findAll('tbody tr')[0]
                .findAll('td')[5]
                .findAll('[data-slot=badge]'),
        ).toHaveLength(2);
    });

    it('hides a hidden column', async () => {
        const { wrapper, table } = render();

        table.getColumn('price')?.toggleVisibility(false);
        await nextTick();

        expect(texts(wrapper, 'thead th')).not.toContain('Price');
        expect(wrapper.findAll('tbody tr')[0].findAll('td')).toHaveLength(6);
    });

    it('says when there are no results, across every column', () => {
        const { wrapper } = render(
            resource({ total: 0, from: null, to: null, last_page: 1 }, []),
        );
        const cell = wrapper.find('tbody td');

        expect(cell.text()).toBe('No results.');
        expect(cell.attributes('colspan')).toBe('7');
    });

    it('takes a slot for a cell or a header, also for ids with a dot', () => {
        const { wrapper } = render(resource(), {
            'cell-price': ({ value }) => h('b', `$${String(value)}`),
            'cell-category.name': ({ value, row }) =>
                h('i', `${String(value)}#${(row as { name: string }).name}`),
            'header-price': ({ column }) =>
                h('u', `Cost (${(column as { id: string }).id})`),
        });
        const cells = wrapper.findAll('tbody tr')[0].findAll('td');

        expect(cells[2].find('b').text()).toBe('$1234.5');
        expect(cells[1].find('i').text()).toBe('Muebles#Mesa de roble');
        expect(wrapper.findAll('thead th')[2].text()).toBe('Cost (price)');
    });
});

describe('DataTable time zone', () => {
    it('shows datetimes in the table time zone', () => {
        const products = resource({ timezone: 'UTC' }, [
            { id: 1, published_at: '2026-12-17T02:59:00Z' },
        ]);

        products.meta.columns = [
            {
                id: 'published_at',
                type: 'datetime',
                label: 'Published',
                sortable: false,
                searchable: false,
                filterable: false,
            },
        ];

        const { wrapper } = render(products);

        expect(wrapper.find('tbody td').text()).toContain('Dec 17, 2026');
    });
});

describe('DataTablePagination', () => {
    const pagination = (wrapper: ReturnType<typeof mount>) =>
        wrapper.find('[data-slot=data-table-pagination]');
    const button = (wrapper: ReturnType<typeof mount>, label: string) =>
        wrapper.find(`button[aria-label="${label}"]`);

    it('shows the rows on the page and the page count', () => {
        const { wrapper } = render(
            resource({ current_page: 2, from: 11, to: 20 }),
        );

        expect(pagination(wrapper).text()).toContain('Showing 11–20 of 42');
        expect(pagination(wrapper).text()).toContain('Page 2 of 5');
        expect(pagination(wrapper).text()).toContain('Rows per page');
        expect(
            pagination(wrapper).find('[data-slot=select-trigger]').text(),
        ).toBe('10');
    });

    it('turns the buttons off at the edges', () => {
        const first = render(resource()).wrapper;

        expect(
            button(first, 'Go to first page').attributes('disabled'),
        ).toBeDefined();
        expect(
            button(first, 'Go to previous page').attributes('disabled'),
        ).toBeDefined();
        expect(
            button(first, 'Go to next page').attributes('disabled'),
        ).toBeUndefined();

        const last = render(
            resource({ current_page: 5, from: 41, to: 42 }),
        ).wrapper;

        expect(
            button(last, 'Go to next page').attributes('disabled'),
        ).toBeDefined();
        expect(
            button(last, 'Go to last page').attributes('disabled'),
        ).toBeDefined();
        expect(
            button(last, 'Go to previous page').attributes('disabled'),
        ).toBeUndefined();
    });

    it('says page 1 of 1 and nothing shown without rows', () => {
        const { wrapper } = render(
            resource({ total: 0, from: null, to: null, last_page: 1 }, []),
        );

        expect(pagination(wrapper).text()).toContain('Page 1 of 1');
        expect(pagination(wrapper).text()).toContain('No rows');
    });

    it('visits the next, last, previous and first page', async () => {
        const { wrapper } = render(
            resource({ current_page: 3, from: 21, to: 30 }),
        );

        for (const label of [
            'Go to next page',
            'Go to last page',
            'Go to previous page',
            'Go to first page',
        ]) {
            await button(wrapper, label).trigger('click');
        }

        expect(inertia.get.mock.calls.map(([url]) => url)).toEqual([
            '/products?page=4',
            '/products?page=5',
            '/products?page=2',
            '/products',
        ]);
    });

    it('changes the page size from the options in meta', async () => {
        const { wrapper } = render(resource({ current_page: 3, per_page: 15 }));
        const select = wrapper.findComponent({ name: 'SelectRoot' });

        expect(select.props('modelValue') as string).toBe('15');

        // Reka opens the list on pointerdown, in a portal on <body>.
        await pagination(wrapper)
            .find('[data-slot=select-trigger]')
            .trigger('pointerdown', {
                button: 0,
                ctrlKey: false,
                pointerType: 'mouse',
            });
        await nextTick();

        expect(
            Array.from(
                document.querySelectorAll('[data-slot=select-item]'),
            ).map((node) => node.textContent?.trim()),
        ).toEqual(['10', '15', '20', '50']);

        select.vm.$emit('update:modelValue', '20');
        await nextTick();

        expect(inertia.get).toHaveBeenCalledWith(
            '/products?per_page=20',
            {},
            expect.objectContaining({ only: ['products'] }),
        );
    });
});

describe('DataTableColumnHeader', () => {
    // Reka's dropdown opens on click (its Select on pointerdown), in a portal on <body>.
    // Name and price sortable, the rest not.
    function sortable(meta: Partial<DataTableResource['meta']> = {}) {
        const products = resource(meta);

        products.meta.columns = products.meta.columns.map((column) =>
            ['name', 'price'].includes(column.id)
                ? { ...column, sortable: true }
                : column,
        );

        return products;
    }

    const head = (wrapper: ReturnType<typeof mount>, label: string) =>
        wrapper.findAll('thead th').find((th) => th.text() === label)!;

    async function choose(
        wrapper: ReturnType<typeof mount>,
        label: string,
        item: 'Asc' | 'Desc',
    ) {
        await head(wrapper, label)
            .find('button')
            .trigger('click', { button: 0 });
        await nextTick();

        const entry = Array.from(
            document.querySelectorAll(
                '[data-slot=dropdown-menu-checkbox-item]',
            ),
        ).find((node) => node.textContent?.trim() === item) as HTMLElement;

        entry.click();
        await nextTick();
    }

    it('gives every header a menu, with an arrow only when it sorts', () => {
        const { wrapper } = render(sortable());

        expect(
            head(wrapper, 'Price').find('button').attributes('data-direction'),
        ).toBe('none');
        expect(head(wrapper, 'Price').find('svg').exists()).toBe(true);
        expect(head(wrapper, 'Status').find('button').exists()).toBe(true);
        expect(
            head(wrapper, 'Status').find('button').attributes('data-direction'),
        ).toBeUndefined();
        expect(head(wrapper, 'Status').find('svg').exists()).toBe(false);
        expect(head(wrapper, 'Price').attributes('aria-sort')).toBeUndefined();
    });

    const items = () =>
        Array.from(
            document.querySelectorAll<HTMLElement>(
                '[data-slot=dropdown-menu-checkbox-item], [data-slot=dropdown-menu-item]',
            ),
        );

    it('hides a column from its header menu, sortable or not', async () => {
        const { wrapper, table } = render(sortable());

        await head(wrapper, 'Status')
            .find('button')
            .trigger('click', { button: 0 });
        await nextTick();

        expect(items().map((item) => item.textContent?.trim())).toEqual([
            'Hide',
        ]);

        items()[0].click();
        await nextTick();

        expect(table.getColumn('status')?.getIsVisible()).toBe(false);
        expect(texts(wrapper, 'thead th')).not.toContain('Status');

        await head(wrapper, 'Price')
            .find('button')
            .trigger('click', { button: 0 });
        await nextTick();

        expect(items().map((item) => item.textContent?.trim())).toEqual([
            'Asc',
            'Desc',
            'Hide',
        ]);

        items().at(-1)!.click();
        await nextTick();

        expect(texts(wrapper, 'thead th')).not.toContain('Price');
        expect(inertia.get).not.toHaveBeenCalled();
    });

    it('shows the active sort on its header and in its menu', async () => {
        const { wrapper } = render(
            sortable({
                sort: [
                    { id: 'price', desc: true },
                    { id: 'name', desc: false },
                ],
            }),
        );

        expect(
            head(wrapper, 'Price').find('button').attributes('data-direction'),
        ).toBe('desc');
        expect(
            head(wrapper, 'Name').find('button').attributes('data-direction'),
        ).toBe('asc');
        // ARIA allows one sorted header: the first sort.
        expect(head(wrapper, 'Price').attributes('aria-sort')).toBe(
            'descending',
        );
        expect(head(wrapper, 'Name').attributes('aria-sort')).toBeUndefined();

        await head(wrapper, 'Price')
            .find('button')
            .trigger('click', { button: 0 });
        await nextTick();

        const checked = Array.from(
            document.querySelectorAll(
                '[data-slot=dropdown-menu-checkbox-item]',
            ),
        ).map((node) => [
            node.textContent?.trim(),
            node.getAttribute('aria-checked'),
        ]);

        expect(checked).toEqual([
            ['Asc', 'false'],
            ['Desc', 'true'],
        ]);
    });

    it('sorts from the first page', async () => {
        const { wrapper } = render(sortable({ current_page: 3 }));

        await choose(wrapper, 'Price', 'Asc');

        expect(inertia.get).toHaveBeenCalledWith(
            '/products?sort=price',
            {},
            expect.objectContaining({ only: ['products'] }),
        );
    });

    it('puts the chosen column before the earlier sort', async () => {
        const { wrapper } = render(
            sortable({ sort: [{ id: 'name', desc: false }] }),
        );

        await choose(wrapper, 'Price', 'Desc');

        expect(inertia.get.mock.calls[0][0]).toBe('/products?sort=-price,name');
    });

    it('removes the sort chosen again', async () => {
        const { wrapper } = render(
            sortable({ sort: [{ id: 'price', desc: true }] }),
        );

        await choose(wrapper, 'Price', 'Desc');

        expect(inertia.get.mock.calls[0][0]).toBe('/products');
    });

    it('keeps the menu in a header slot with another label', async () => {
        const { wrapper } = render(sortable(), {
            'header-price': ({ column }) =>
                h(DataTableColumnHeader, {
                    column: column as never,
                    label: 'Cost',
                }),
        });

        expect(head(wrapper, 'Cost').find('button').exists()).toBe(true);

        await choose(wrapper, 'Cost', 'Desc');

        expect(inertia.get.mock.calls[0][0]).toBe('/products?sort=-price');
    });
});

describe('DataTableToolbar', () => {
    type Table = VueTable<DataTableFeatures, DataTableRow>;

    // Name searchable and filterable; the other columns neither.
    function filterable(meta: Partial<DataTableResource['meta']> = {}) {
        const products = resource(meta);

        products.meta.columns = products.meta.columns.map((column) =>
            column.id === 'name'
                ? { ...column, searchable: true, filterable: true }
                : column,
        );

        return products;
    }

    function toolbar(
        products: DataTableResource,
        children: (table: Table) => unknown[],
        actions?: () => unknown,
    ) {
        const Page = defineComponent({
            setup() {
                const { table } = useDataTable(() => products, {
                    only: ['products'],
                });

                return () =>
                    h(DataTable, { table }, () =>
                        h(
                            DataTableToolbar,
                            { table },
                            {
                                default: () => children(table),
                                ...(actions ? { actions } : {}),
                            },
                        ),
                    );
            },
        });

        return mount(Page, { attachTo: document.body });
    }

    const search = (table: Table) =>
        h(DataTableSearch, { table, placeholder: 'Search products…' });
    const nameFilter = (table: Table) =>
        h(DataTableTextFilter, {
            table,
            column: 'name',
            placeholder: 'Filter names…',
        });
    const reset = (wrapper: ReturnType<typeof mount>) =>
        wrapper.find('button[aria-label="Reset filters"]');

    it('keeps every button the same small size', () => {
        const products = filterable({
            filters: [{ id: 'name', value: 'mesa' }],
        });

        products.meta.columns = products.meta.columns.map((column) =>
            column.id === 'featured' ? { ...column, filterable: true } : column,
        );

        const wrapper = toolbar(products, (table) => [
            nameFilter(table),
            h(DataTableFacetedFilter, { table, column: 'featured' }),
        ]);
        const buttons = wrapper
            .find('[data-slot=data-table-toolbar]')
            .findAll('button');

        expect(buttons).toHaveLength(2);
        expect(
            buttons.map((button) => [
                button.text(),
                button.attributes('data-size'),
            ]),
        ).toEqual(buttons.map((button) => [button.text(), 'sm']));
    });

    let warn: ReturnType<typeof vi.spyOn>;

    beforeEach(() => {
        vi.useFakeTimers();
        warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
    });

    afterEach(() => {
        vi.useRealTimers();
        warn.mockRestore();
    });

    it('searches after the typing stops and clears at once', async () => {
        const wrapper = toolbar(filterable({ search: 'mesa' }), (table) => [
            search(table),
        ]);
        const input = wrapper.find('input[aria-label="Search products…"]');

        expect((input.element as HTMLInputElement).value).toBe('mesa');

        await input.setValue('me');
        expect(inertia.get).not.toHaveBeenCalled();
        vi.advanceTimersByTime(300);
        expect(inertia.get.mock.calls[0][0]).toBe('/products?search=me');

        await input.setValue('');
        expect(inertia.get.mock.calls[1][0]).toBe('/products');
    });

    it('filters one column by its text', async () => {
        const wrapper = toolbar(
            filterable({ filters: [{ id: 'name', value: 'roble' }] }),
            (table) => [nameFilter(table)],
        );
        const input = wrapper.find('input[aria-label="Filter names…"]');

        expect((input.element as HTMLInputElement).value).toBe('roble');

        await input.setValue('mesa');
        vi.advanceTimersByTime(300);
        expect(inertia.get.mock.calls[0][0]).toBe(
            '/products?filter[name]=mesa',
        );

        await input.setValue(' ');
        expect(inertia.get.mock.calls[1][0]).toBe('/products');
    });

    it('renders nothing and warns for a column the server does not let filter', () => {
        const wrapper = toolbar(filterable(), (table) => [
            h(DataTableTextFilter, { table, column: 'category.name' }),
            h(DataTableTextFilter, { table, column: 'status' }),
            h(DataTableTextFilter, { table, column: 'nope' }),
        ]);

        expect(
            wrapper.find('[data-slot=data-table-toolbar] input').exists(),
        ).toBe(false);
        expect(warn.mock.calls.map(([message]) => String(message))).toEqual([
            expect.stringContaining('"category.name" is not filterable'),
            expect.stringContaining('"status" is not a text column'),
            expect.stringContaining('"nope" is not a column of this table'),
        ]);
    });

    it('renders no search and warns without searchable columns', () => {
        const wrapper = toolbar(resource(), (table) => [search(table)]);

        expect(wrapper.find('input').exists()).toBe(false);
        expect(String(warn.mock.calls[0]?.[0])).toContain(
            'no searchable column',
        );
    });

    it('offers a reset only with a search or a filter, in one visit', async () => {
        expect(
            reset(toolbar(filterable(), (table) => [search(table)])).exists(),
        ).toBe(false);

        const wrapper = toolbar(
            filterable({
                search: 'mesa',
                filters: [{ id: 'name', value: 'roble' }],
                current_page: 2,
            }),
            (table) => [search(table), nameFilter(table)],
        );

        await reset(wrapper).trigger('click');
        vi.runAllTimers();

        expect(inertia.get).toHaveBeenCalledTimes(1);
        expect(inertia.get.mock.calls[0][0]).toBe('/products');
    });

    it('puts the filters on the left and the actions on the right', () => {
        const wrapper = toolbar(
            filterable(),
            (table) => [search(table)],
            () => h('button', { id: 'action' }, 'Act'),
        );
        const [left, right] = wrapper
            .find('[data-slot=data-table-toolbar]')
            .findAll(':scope > div');

        expect(left.find('input[aria-label="Search products…"]').exists()).toBe(
            true,
        );
        expect(right.find('#action').exists()).toBe(true);
    });
});

describe('DataTableSortMenu', () => {
    // Name, price and released sortable.
    function products(meta: Partial<DataTableResource['meta']> = {}) {
        const resourceWithSorts = resource(meta);

        resourceWithSorts.meta.columns = resourceWithSorts.meta.columns.map(
            (column) =>
                ['name', 'price', 'released_on'].includes(column.id)
                    ? { ...column, sortable: true }
                    : column,
        );

        return resourceWithSorts;
    }

    function menu(resourceWithSorts: DataTableResource) {
        const Page = defineComponent({
            setup() {
                const { table } = useDataTable(() => resourceWithSorts, {
                    only: ['products'],
                });

                return () => h(DataTableSortMenu, { table });
            },
        });

        return mount(Page, { attachTo: document.body });
    }

    const body = (selector: string) =>
        Array.from(document.querySelectorAll<HTMLElement>(selector));

    // Reka's popover renders its content a moment after the click.
    async function open(wrapper: ReturnType<typeof mount>) {
        await wrapper.find('button[aria-label="Sort"]').trigger('click');
        await vi.waitFor(() =>
            expect(
                document.querySelector('[data-slot=popover-content]'),
            ).not.toBeNull(),
        );
    }

    const rows = () =>
        body('[data-slot=data-table-sort-item]').map((row) => [
            row
                .querySelector('[data-slot=data-table-sort-column]')
                ?.textContent?.trim(),
            row
                .querySelector('[data-slot=select-trigger]')
                ?.textContent?.trim(),
        ]);

    it('counts the sorts on its trigger', () => {
        expect(menu(products()).find('[data-slot=badge]').exists()).toBe(false);
        expect(
            menu(
                products({
                    sort: [
                        { id: 'price', desc: true },
                        { id: 'name', desc: false },
                    ],
                }),
            )
                .find('[data-slot=badge]')
                .text(),
        ).toBe('2');
    });

    it('lists each sort with its column and direction', async () => {
        const wrapper = menu(
            products({
                sort: [
                    { id: 'price', desc: true },
                    { id: 'name', desc: false },
                ],
            }),
        );

        await open(wrapper);

        expect(document.body.textContent).toContain('Sort by');
        expect(rows()).toEqual([
            ['Price', 'Desc'],
            ['Name', 'Asc'],
        ]);
    });

    it('says when there is no sort', async () => {
        await open(menu(products()));

        expect(document.body.textContent).toContain('No sorting applied');
        expect(
            body('button').some(
                (button) => button.textContent?.trim() === 'Reset sorting',
            ),
        ).toBe(false);
    });

    it('adds a sort at the end, and stops at max_sorts', async () => {
        const wrapper = menu(products({ sort: [{ id: 'price', desc: true }] }));

        await open(wrapper);
        body('button')
            .find((button) => button.textContent?.trim() === 'Add sort')!
            .click();
        await nextTick();

        expect(inertia.get.mock.calls[0][0]).toBe('/products?sort=-price,name');

        wrapper.unmount();
        const full = menu(
            products({
                max_sorts: 2,
                sort: [
                    { id: 'price', desc: true },
                    { id: 'name', desc: false },
                ],
            }),
        );

        await open(full);
        expect(
            body('button')
                .find((button) => button.textContent?.trim() === 'Add sort')!
                .hasAttribute('disabled'),
        ).toBe(true);
    });

    it('changes the direction of a sort in its place', async () => {
        const wrapper = menu(
            products({
                sort: [
                    { id: 'price', desc: true },
                    { id: 'name', desc: false },
                ],
            }),
        );

        await open(wrapper);
        const [, nameDirection] = wrapper.findAllComponents({
            name: 'SelectRoot',
        });

        nameDirection.vm.$emit('update:modelValue', 'desc');
        await nextTick();

        expect(inertia.get.mock.calls[0][0]).toBe(
            '/products?sort=-price,-name',
        );
    });

    it('changes the column of a sort to one not in use', async () => {
        const wrapper = menu(
            products({
                sort: [
                    { id: 'price', desc: true },
                    { id: 'name', desc: false },
                ],
            }),
        );

        await open(wrapper);
        body('[data-slot=data-table-sort-column]')[1].click();
        await vi.waitFor(() =>
            expect(
                document.querySelector('[data-slot=command-item]'),
            ).not.toBeNull(),
        );

        const choices = body('[data-slot=command-item]');

        expect(choices.map((item) => item.textContent?.trim())).toEqual([
            'Name',
            'Released',
        ]);

        choices[1].click();
        await nextTick();

        expect(inertia.get.mock.calls[0][0]).toBe(
            '/products?sort=-price,released_on',
        );
    });

    it('removes one sort, or all of them', async () => {
        const wrapper = menu(
            products({
                sort: [
                    { id: 'price', desc: true },
                    { id: 'name', desc: false },
                ],
            }),
        );

        await open(wrapper);
        body('button[aria-label="Remove sort"]')[0].click();
        await nextTick();
        body('button')
            .find((button) => button.textContent?.trim() === 'Reset sorting')!
            .click();
        await nextTick();

        expect(inertia.get.mock.calls.map(([url]) => url)).toEqual([
            '/products?sort=name',
            '/products',
        ]);
    });
});

describe('DataTableFacetedFilter', () => {
    // Status, featured and tags filterable.
    function products(meta: Partial<DataTableResource['meta']> = {}) {
        const filterable = resource(meta);

        filterable.meta.columns = filterable.meta.columns.map((column) =>
            ['status', 'featured', 'tags.name', 'name'].includes(column.id)
                ? { ...column, filterable: true }
                : column,
        );

        return filterable;
    }

    function filter(products: DataTableResource, column: string) {
        const Page = defineComponent({
            setup() {
                const { table } = useDataTable(() => products, {
                    only: ['products'],
                });

                return () => h(DataTableFacetedFilter, { table, column });
            },
        });

        return mount(Page, { attachTo: document.body });
    }

    const body = (selector: string) =>
        Array.from(document.querySelectorAll<HTMLElement>(selector));

    const items = () => body('[data-slot=command-item]');

    const item = (label: string) =>
        items().find((element) => element.textContent?.includes(label))!;

    async function open(wrapper: ReturnType<typeof mount>) {
        await wrapper
            .find('[data-slot=data-table-faceted-filter]')
            .trigger('click');
        await vi.waitFor(() =>
            expect(
                document.querySelector('[data-slot=command-item]'),
            ).not.toBeNull(),
        );
    }

    const urls = () => inertia.get.mock.calls.map(([url]) => url);

    it('shows the column label, and the selected options as badges', () => {
        expect(
            filter(products(), 'status')
                .find('[data-slot=data-table-faceted-filter]')
                .text(),
        ).toBe('Status');

        const selected = filter(
            products({ filters: [{ id: 'status', value: ['draft'] }] }),
            'status',
        );

        expect(texts(selected, '[data-slot=badge]')).toContain('Draft');
    });

    it('sums up more than two selected options', () => {
        const wrapper = filter(
            products({
                filters: [
                    { id: 'tags.name', value: ['sale', 'eco'], empty: true },
                ],
            }),
            'tags.name',
        );

        expect(texts(wrapper, '[data-slot=badge]')).toContain('3 selected');
    });

    it('checks options in any order and sends them in declared order', async () => {
        const wrapper = filter(products(), 'status');

        await open(wrapper);
        item('Active').click();
        await nextTick();
        item('Draft').click();
        await nextTick();

        expect(urls()).toEqual([
            '/products?filter[status][]=active',
            '/products?filter[status][]=draft&filter[status][]=active',
        ]);
    });

    it('unchecks a checked option', async () => {
        const wrapper = filter(
            products({
                filters: [{ id: 'status', value: ['draft', 'active'] }],
            }),
            'status',
        );

        await open(wrapper);
        item('Draft').click();
        await nextTick();

        expect(urls()).toEqual(['/products?filter[status][]=active']);
    });

    it('counts each choice from the facet, No value included', async () => {
        const wrapper = filter(
            products({
                facets: {
                    status: [
                        { value: 'draft', count: 4 },
                        { value: 'active', count: 0 },
                        { value: null, count: 2 },
                    ],
                },
            }),
            'status',
        );

        await open(wrapper);

        expect(
            items().map((element) => [
                element
                    .querySelector('[data-slot=data-table-facet-label]')
                    ?.textContent?.trim(),
                element
                    .querySelector('[data-slot=data-table-facet-count]')
                    ?.textContent?.trim(),
            ]),
        ).toEqual([
            ['Draft', '4'],
            ['Active', '0'],
            ['No value', '2'],
        ]);

        item('No value').click();
        await nextTick();

        expect(urls()).toEqual(['/products?filter[status][empty]=true']);
    });

    it('filters booleans with Yes, No, or both', async () => {
        const wrapper = filter(products(), 'featured');

        await open(wrapper);
        item('Yes').click();
        await nextTick();
        item('No').click();
        await nextTick();

        expect(urls()).toEqual([
            '/products?filter[featured]=true',
            '/products?filter[featured][empty]=false',
        ]);
    });

    it('clears its filter from the list or from the button', async () => {
        const wrapper = filter(
            products({ filters: [{ id: 'status', value: ['draft'] }] }),
            'status',
        );

        await wrapper
            .find('[aria-label="Clear Status filter"]')
            .trigger('click');
        await nextTick();
        expect(urls()).toEqual(['/products']);

        inertia.get.mockClear();
        wrapper.unmount();
        const again = filter(
            products({ filters: [{ id: 'status', value: ['draft'] }] }),
            'status',
        );

        await open(again);
        item('Clear filters').click();
        await nextTick();
        expect(urls()).toEqual(['/products']);
    });

    it('renders nothing and warns for a column it cannot filter', () => {
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});

        for (const column of ['name', 'nope', 'released_on']) {
            expect(filter(products(), column).find('button').exists()).toBe(
                false,
            );
        }

        expect(warn.mock.calls.map(([message]) => message)).toEqual([
            expect.stringContaining(
                '"name" is not an option or boolean column',
            ),
            expect.stringContaining('"nope" is not a column of this table'),
            expect.stringContaining(
                '"released_on" is not an option or boolean column',
            ),
        ]);

        warn.mockClear();
        filter(resource(), 'status');
        expect(warn.mock.calls[0][0]).toContain('"status" is not filterable');
        warn.mockRestore();
    });
});

describe('DataTableRangeFilter', () => {
    // Price filterable and faceted; released_on filterable.
    function products(meta: Partial<DataTableResource['meta']> = {}) {
        const filterable = resource({
            facets: { price: { min: 3.5, max: 2499, empty: 0 } },
            ...meta,
        });

        filterable.meta.columns = filterable.meta.columns.map((column) =>
            ['price', 'released_on'].includes(column.id)
                ? { ...column, filterable: true }
                : column,
        );

        return filterable;
    }

    function filter(products: DataTableResource, column: string) {
        const Page = defineComponent({
            setup() {
                const { table } = useDataTable(() => products, {
                    only: ['products'],
                });

                return () => h(DataTableRangeFilter, { table, column });
            },
        });

        return mount(Page, { attachTo: document.body });
    }

    const input = (label: string) =>
        document.querySelector<HTMLInputElement>(
            `input[aria-label="${label}"]`,
        )!;

    async function open(wrapper: ReturnType<typeof mount>) {
        await wrapper
            .find('[data-slot=data-table-range-filter]')
            .trigger('click');
        await vi.waitFor(() => expect(input('Min')).not.toBeNull());
    }

    async function type(label: string, value: string) {
        const field = input(label);

        field.value = value;
        field.dispatchEvent(new Event('input'));
        await nextTick();
    }

    const urls = () => inertia.get.mock.calls.map(([url]) => url);

    afterEach(() => {
        vi.useRealTimers();
    });

    it('shows the label, and the range once it filters', () => {
        expect(
            filter(products(), 'price')
                .find('[data-slot=data-table-range-filter]')
                .text(),
        ).toBe('Price');
        expect(
            filter(
                products({ filters: [{ id: 'price', value: [10, null] }] }),
                'price',
            )
                .find('[data-slot=data-table-range-filter]')
                .text(),
        ).toContain('≥ 10');
    });

    it('offers the facet bounds and a slider between them', async () => {
        await open(filter(products(), 'price'));

        expect(input('Min').placeholder).toBe('3.5');
        expect(input('Max').placeholder).toBe('2499');
        expect(document.querySelector('[data-slot=slider]')).not.toBeNull();
    });

    it('has no slider without a facet', async () => {
        await open(filter(products({ facets: {} }), 'price'));

        expect(input('Min').placeholder).toBe('');
        expect(document.querySelector('[data-slot=slider]')).toBeNull();
    });

    it('filters once the typing stops', async () => {
        const wrapper = filter(products(), 'price');

        await open(wrapper);
        vi.useFakeTimers();
        await type('Min', '1');
        await type('Min', '10');
        expect(urls()).toEqual([]);

        vi.advanceTimersByTime(300);
        expect(urls()).toEqual(['/products?filter[price][gte]=10']);

        await type('Max', '50');
        vi.advanceTimersByTime(300);
        expect(urls().at(-1)).toBe(
            '/products?filter[price][gte]=10&filter[price][lte]=50',
        );
    });

    it('keeps the rows without a value that the URL asked for', async () => {
        const wrapper = filter(
            products({
                filters: [{ id: 'price', value: [10, null], empty: true }],
            }),
            'price',
        );

        await open(wrapper);
        vi.useFakeTimers();
        await type('Min', '20');
        vi.advanceTimersByTime(300);

        expect(urls()).toEqual([
            '/products?filter[price][gte]=20&filter[price][empty]=true',
        ]);
    });

    const noValue = () =>
        document.querySelector<HTMLElement>(
            '[data-slot=data-table-empty-filter]',
        );
    const noValueCheck = () =>
        noValue()!.querySelector<HTMLElement>('[role=checkbox]')!;
    const counted = (empty: number) => ({
        price: { min: 3.5, max: 2499, empty },
    });

    it('offers No value when its facet counts rows without one, or while it is on', async () => {
        const view1 = filter(products(), 'price');
        await open(view1);
        expect(noValue()).toBeNull();
        view1.unmount();

        const view2 = filter(products({ facets: counted(4) }), 'price');
        await open(view2);
        expect(noValue()?.textContent).toContain('No value');
        expect(
            noValue()?.querySelector('[data-slot=data-table-empty-count]')
                ?.textContent,
        ).toBe('4');
        expect(noValueCheck().getAttribute('aria-checked')).toBe('false');
        view2.unmount();

        const view3 = filter(
            products({
                filters: [{ id: 'price', value: null, empty: true }],
            }),
            'price',
        );
        await open(view3);
        expect(noValueCheck().getAttribute('aria-checked')).toBe('true');
    });

    it('keeps the rows without a value at once, alone or next to a range', async () => {
        const view4 = filter(products({ facets: counted(4) }), 'price');
        await open(view4);
        noValueCheck().click();
        await nextTick();

        expect(urls()).toEqual(['/products?filter[price][empty]=true']);
        view4.unmount();
        inertia.get.mockClear();

        const view5 = filter(
            products({
                facets: counted(4),
                filters: [{ id: 'price', value: [10, 50] }],
            }),
            'price',
        );
        await open(view5);
        vi.useFakeTimers();
        noValueCheck().click();
        await nextTick();

        expect(urls()).toEqual([
            '/products?filter[price][gte]=10&filter[price][lte]=50&filter[price][empty]=true',
        ]);
    });

    it('turns No value off, leaving the range or no filter', async () => {
        const view6 = filter(
            products({
                filters: [{ id: 'price', value: null, empty: true }],
            }),
            'price',
        );
        await open(view6);
        noValueCheck().click();
        await nextTick();

        expect(urls()).toEqual(['/products']);
        view6.unmount();
        inertia.get.mockClear();

        const view7 = filter(
            products({
                filters: [{ id: 'price', value: [10, null], empty: true }],
            }),
            'price',
        );
        await open(view7);
        noValueCheck().click();
        await nextTick();

        expect(urls()).toEqual(['/products?filter[price][gte]=10']);
    });

    it('says No value on its button, after the range', () => {
        const label = (state: DataTableResource['meta']['filters'][number]) =>
            filter(products({ filters: [state] }), 'price')
                .findAll('[data-slot=data-table-range-filter] > span')
                .at(-1)
                ?.text();

        expect(label({ id: 'price', value: null, empty: true })).toBe(
            'No value',
        );
        expect(label({ id: 'price', value: [10, null], empty: true })).toBe(
            '≥ 10, No value',
        );
    });

    it('clears its filter from the popover or from the button', async () => {
        const filtered = products({
            filters: [{ id: 'price', value: [10, 50] }],
        });
        const wrapper = filter(filtered, 'price');

        await wrapper
            .find('[aria-label="Clear Price filter"]')
            .trigger('click');
        expect(urls()).toEqual(['/products']);

        inertia.get.mockClear();
        wrapper.unmount();
        const again = filter(filtered, 'price');

        await open(again);
        Array.from(document.querySelectorAll('button'))
            .find((button) => button.textContent?.trim() === 'Clear filter')!
            .click();
        await nextTick();

        expect(urls()).toEqual(['/products']);
    });

    it('renders nothing and warns for a column it cannot filter', () => {
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});

        for (const column of ['released_on', 'nope']) {
            expect(filter(products(), column).find('button').exists()).toBe(
                false,
            );
        }

        filter(resource(), 'price');

        expect(warn.mock.calls.map(([message]) => message)).toEqual([
            expect.stringContaining('"released_on" is not a number column'),
            expect.stringContaining('"nope" is not a column of this table'),
            expect.stringContaining('"price" is not filterable'),
        ]);
        warn.mockRestore();
    });
});

describe('DataTableDateFilter', () => {
    // released_on filterable and faceted; price filterable.
    function products(meta: Partial<DataTableResource['meta']> = {}) {
        const filterable = resource({
            facets: {
                released_on: { min: '2026-01-04', max: '2026-12-20', empty: 0 },
            },
            ...meta,
        });

        filterable.meta.columns = filterable.meta.columns.map((column) =>
            ['price', 'released_on'].includes(column.id)
                ? { ...column, filterable: true }
                : column,
        );

        return filterable;
    }

    function filter(products: DataTableResource, column: string) {
        const Page = defineComponent({
            setup() {
                const { table } = useDataTable(() => products, {
                    only: ['products'],
                });

                return () => h(DataTableDateFilter, { table, column });
            },
        });

        return mount(Page, { attachTo: document.body });
    }

    const trigger = (wrapper: ReturnType<typeof mount>) =>
        wrapper.find('[data-slot=data-table-date-filter]');

    async function open(wrapper: ReturnType<typeof mount>) {
        await trigger(wrapper).trigger('click');
        await vi.waitFor(() =>
            expect(
                document.querySelector('[data-slot=range-calendar]'),
            ).not.toBeNull(),
        );
    }

    const cell = (value: string) =>
        document.querySelector<HTMLElement>(
            `[data-value="${value}"]:not([data-outside-view])`,
        );

    const picker = (label: string) =>
        document.querySelector<HTMLSelectElement>(
            `select[aria-label="${label}"]`,
        )!;

    // The month the calendar shows, from its month and year pickers.
    const shown = () =>
        `${picker('Choose the month').value}/${picker('Choose the year').value}`;

    const urls = () => inertia.get.mock.calls.map(([url]) => url);

    // Reka moves the calendar's range in watchers, after the click.
    const settle = () => new Promise((resolve) => setTimeout(resolve, 0));

    it('shows the label, and the days once it filters', () => {
        expect(trigger(filter(products(), 'released_on')).text()).toBe(
            'Released',
        );
        expect(
            trigger(
                filter(
                    products({
                        filters: [
                            {
                                id: 'released_on',
                                value: ['2026-12-01', '2026-12-17'],
                            },
                        ],
                    }),
                    'released_on',
                ),
            ).text(),
        ).toContain('Dec 1, 2026 – Dec 17, 2026');
    });

    it('opens on the month of the latest day, and filters once both ends are chosen', async () => {
        const wrapper = filter(products(), 'released_on');

        await open(wrapper);
        expect(shown()).toBe('12/2026');

        cell('2026-12-03')!.click();
        await settle();
        expect(urls()).toEqual([]);

        // Reka closes a range on the day the pointer is over, as a user's mouse would be.
        cell('2026-12-09')!.dispatchEvent(new MouseEvent('mouseenter'));
        await settle();
        cell('2026-12-09')!.click();
        await vi.waitFor(() =>
            expect(urls()).toEqual([
                '/products?filter[released_on][gte]=2026-12-03&filter[released_on][lte]=2026-12-09',
            ]),
        );
    });

    it('opens on the month a filter starts', async () => {
        await open(
            filter(
                products({
                    filters: [
                        {
                            id: 'released_on',
                            value: ['2026-03-02', '2026-03-05'],
                        },
                    ],
                }),
                'released_on',
            ),
        );

        expect(shown()).toBe('3/2026');
        expect(cell('2026-03-02')?.hasAttribute('data-selected')).toBe(true);
    });

    it('clears its filter from its button', async () => {
        const wrapper = filter(
            products({
                filters: [
                    { id: 'released_on', value: ['2026-12-01', '2026-12-17'] },
                ],
            }),
            'released_on',
        );

        await wrapper
            .find('[aria-label="Clear Released filter"]')
            .trigger('click');
        await settle();

        expect(urls()).toEqual(['/products']);
    });

    const noValueCheck = () =>
        document.querySelector<HTMLElement>(
            '[data-slot=data-table-empty-filter] [role=checkbox]',
        );

    it('offers No value when its facet counts rows without one, and keeps them at once', async () => {
        const view8 = filter(products(), 'released_on');
        await open(view8);
        expect(noValueCheck()).toBeNull();
        view8.unmount();

        const view9 = filter(
            products({
                facets: {
                    released_on: {
                        min: '2026-01-04',
                        max: '2026-12-20',
                        empty: 3,
                    },
                },
                filters: [
                    {
                        id: 'released_on',
                        value: ['2026-12-01', '2026-12-17'],
                    },
                ],
            }),
            'released_on',
        );
        await open(view9);
        expect(
            document.querySelector('[data-slot=data-table-empty-count]')
                ?.textContent,
        ).toBe('3');

        noValueCheck()!.click();
        await nextTick();

        expect(urls()).toEqual([
            '/products?filter[released_on][gte]=2026-12-01&filter[released_on][lte]=2026-12-17&filter[released_on][empty]=true',
        ]);
    });

    it('says No value on its button, and turns it off', async () => {
        const wrapper = filter(
            products({
                filters: [
                    {
                        id: 'released_on',
                        value: ['2026-12-01', '2026-12-17'],
                        empty: true,
                    },
                ],
            }),
            'released_on',
        );

        expect(trigger(wrapper).text()).toContain(
            'Dec 1, 2026 – Dec 17, 2026, No value',
        );

        await open(wrapper);
        noValueCheck()!.click();
        await nextTick();

        expect(urls()).toEqual([
            '/products?filter[released_on][gte]=2026-12-01&filter[released_on][lte]=2026-12-17',
        ]);
    });

    it('jumps to another month and year from its pickers, without filtering', async () => {
        await open(filter(products(), 'released_on'));

        expect(
            Array.from(picker('Choose the year').options).map(
                (option) => option.value,
            ),
        ).toEqual(['2026']);

        picker('Choose the month').value = '2';
        picker('Choose the month').dispatchEvent(new Event('change'));
        await settle();

        expect(shown()).toBe('2/2026');
        expect(cell('2026-02-14')).not.toBeNull();
        expect(urls()).toEqual([]);
    });

    it('renders nothing and warns for a column it cannot filter', () => {
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});

        for (const column of ['price', 'nope']) {
            expect(filter(products(), column).find('button').exists()).toBe(
                false,
            );
        }

        filter(resource(), 'released_on');

        expect(warn.mock.calls.map(([message]) => message)).toEqual([
            expect.stringContaining('"price" is not a date or datetime column'),
            expect.stringContaining('"nope" is not a column of this table'),
            expect.stringContaining('"released_on" is not filterable'),
        ]);
        warn.mockRestore();
    });
});

describe('DataTable row actions', () => {
    const remove = vi.fn();

    function actions(
        products: DataTableResource = resource(),
        props: { rowLabel?: (row: DataTableRow) => string } = {},
    ) {
        const Page = defineComponent({
            setup() {
                const { table } = useDataTable(() => products, {
                    only: ['products'],
                });

                return () =>
                    h('div', [
                        h(DataTableViewOptions, { table }),
                        h(
                            DataTable,
                            { table, ...props },
                            {
                                'row-actions': ({
                                    row,
                                }: {
                                    row: DataTableRow;
                                }) =>
                                    h(
                                        DropdownMenuItem,
                                        { onSelect: () => remove(row) },
                                        () => `Delete ${String(row.name)}`,
                                    ),
                            },
                        ),
                    ]);
            },
        });

        return mount(Page, { attachTo: document.body });
    }

    const buttons = (wrapper: ReturnType<typeof mount>) =>
        wrapper.findAll('tbody [data-slot=data-table-row-actions]');

    beforeEach(() => remove.mockClear());

    it('adds a last column with a menu per row', () => {
        const wrapper = actions();

        expect(texts(wrapper, 'thead th')).toHaveLength(8);
        expect(texts(wrapper, 'thead th').at(-1)).toBe('Actions');
        expect(wrapper.findAll('tbody tr')[0].findAll('td')).toHaveLength(8);
        expect(buttons(wrapper)).toHaveLength(2);
    });

    it('gives the items the row as the server sent it', async () => {
        const wrapper = actions();

        await buttons(wrapper)[1].trigger('click', { button: 0 });
        await nextTick();

        const items = document.querySelectorAll<HTMLElement>(
            '[data-slot=dropdown-menu-item]',
        );
        expect(Array.from(items, (item) => item.textContent?.trim())).toEqual([
            'Delete Silla',
        ]);

        items[0].click();
        expect(remove).toHaveBeenCalledExactlyOnceWith(resource().data[1]);
    });

    it('names each button by its place on the page, or as the app asks', () => {
        const labels = (wrapper: ReturnType<typeof mount>) =>
            buttons(wrapper).map((button) => button.attributes('aria-label'));

        expect(labels(actions())).toEqual([
            'Open actions for row 1',
            'Open actions for row 2',
        ]);
        expect(
            labels(
                actions(resource(), { rowLabel: (row) => String(row.name) }),
            ),
        ).toEqual(['Open actions for Mesa de roble', 'Open actions for Silla']);
    });

    it('counts in the empty row', () => {
        const wrapper = actions(
            resource({ total: 0, from: null, to: null, last_page: 1 }, []),
        );

        expect(wrapper.find('tbody td').attributes('colspan')).toBe('8');
    });

    it('is not a column the view menu can hide', async () => {
        const wrapper = actions();

        await wrapper
            .find('button[aria-label="Toggle columns"]')
            .trigger('click');
        await vi.waitFor(() =>
            expect(
                document.querySelectorAll('[data-slot=command-item]'),
            ).toHaveLength(7),
        );
        expect(
            document.querySelector('[data-slot=command-list]')?.textContent,
        ).not.toContain('Actions');
    });
});

describe('DataTable row selection', () => {
    const three = () => [
        ...resource().data,
        { ...resource().data[1], id: 3, name: 'Lámpara' },
    ];

    function selectable(
        data: DataTableRow[] = three(),
        props: { rowLabel?: (row: DataTableRow) => string } = {},
    ) {
        const products = ref(resource({}, data));
        const given: { rows: DataTableRow[]; clear?: () => void } = {
            rows: [],
        };

        const Page = defineComponent({
            setup() {
                const { table } = useDataTable(() => products.value, {
                    only: ['products'],
                });

                return () =>
                    h('div', [
                        h(DataTableViewOptions, { table }),
                        h(
                            DataTable,
                            { table, ...props },
                            {
                                'selection-actions': (slot: {
                                    rows: DataTableRow[];
                                    clear: () => void;
                                }) => {
                                    Object.assign(given, slot);

                                    return h('button', { id: 'archive' }, 'Go');
                                },
                            },
                        ),
                    ]);
            },
        });

        return {
            wrapper: mount(Page, { attachTo: document.body }),
            products,
            given,
        };
    }

    type Wrapper = ReturnType<typeof mount>;

    const all = (wrapper: Wrapper) => wrapper.find('thead [role=checkbox]');
    const checks = (wrapper: Wrapper) =>
        wrapper.findAll('tbody [role=checkbox]');
    const states = (wrapper: Wrapper) =>
        [all(wrapper), ...checks(wrapper)].map((check) =>
            check.attributes('aria-checked'),
        );
    const bar = (wrapper: Wrapper) =>
        wrapper.find('[data-slot=data-table-selection-bar]');

    it('has no checkboxes unless the app gives actions for the selection', () => {
        const { wrapper } = render();

        expect(wrapper.find('[role=checkbox]').exists()).toBe(false);
        expect(texts(wrapper, 'thead th')).toHaveLength(7);
    });

    it('adds a first column, with the bar hidden until a row is selected', async () => {
        const { wrapper } = selectable();

        expect(wrapper.findAll('thead th')).toHaveLength(8);
        expect(wrapper.find('thead th').find('[role=checkbox]').exists()).toBe(
            true,
        );
        expect(wrapper.find('tbody td').find('[role=checkbox]').exists()).toBe(
            true,
        );
        expect(bar(wrapper).exists()).toBe(false);

        await checks(wrapper)[1].trigger('click');

        expect(bar(wrapper).text()).toContain('1 selected');
        expect(bar(wrapper).attributes('role')).toBe('toolbar');
        expect(wrapper.find('[role=status]').text()).toBe('1 row selected');
        expect(
            wrapper
                .findAll('tbody tr')
                .map((row) => row.attributes('data-state')),
        ).toEqual([undefined, 'selected', undefined]);
        expect(inertia.get).not.toHaveBeenCalled();
    });

    it('selects and clears the page from the header, with a third state for some', async () => {
        const { wrapper } = selectable();

        expect(states(wrapper)).toEqual(['false', 'false', 'false', 'false']);

        await checks(wrapper)[0].trigger('click');
        expect(states(wrapper)).toEqual(['mixed', 'true', 'false', 'false']);
        expect(all(wrapper).find('.lucide-minus').exists()).toBe(true);

        await all(wrapper).trigger('click');
        expect(states(wrapper)).toEqual(['true', 'true', 'true', 'true']);
        expect(all(wrapper).find('.lucide-minus').exists()).toBe(false);
        expect(wrapper.find('[role=status]').text()).toBe('3 rows selected');

        await all(wrapper).trigger('click');
        expect(states(wrapper)).toEqual(['false', 'false', 'false', 'false']);
        expect(bar(wrapper).exists()).toBe(false);
    });

    it('gives the actions the rows as the server sent them', async () => {
        const { wrapper, given } = selectable();

        await checks(wrapper)[2].trigger('click');
        await checks(wrapper)[0].trigger('click');
        expect(given.rows).toEqual([three()[0], three()[2]]);

        given.clear?.();
        await nextTick();
        expect(states(wrapper)).toEqual(['false', 'false', 'false', 'false']);
    });

    it('selects a range with shift', async () => {
        const { wrapper } = selectable();

        await checks(wrapper)[0].trigger('click');
        await checks(wrapper)[2].trigger('click', { shiftKey: true });
        expect(states(wrapper)).toEqual(['true', 'true', 'true', 'true']);

        await checks(wrapper)[1].trigger('click');
        expect(states(wrapper)).toEqual(['mixed', 'true', 'false', 'true']);
    });

    it('unselects the rows that leave the page', async () => {
        const { wrapper, products, given } = selectable();

        await all(wrapper).trigger('click');
        products.value = resource({}, three().slice(1));
        await nextTick();
        expect(given.rows.map((row) => row.id)).toEqual([2, 3]);

        products.value = resource({}, three());
        await nextTick();
        expect(states(wrapper)).toEqual(['mixed', 'false', 'true', 'true']);
    });

    it('names each checkbox', () => {
        const labels = ({ wrapper }: ReturnType<typeof selectable>) =>
            [all(wrapper), ...checks(wrapper)].map((check) =>
                check.attributes('aria-label'),
            );

        expect(labels(selectable(resource().data))).toEqual([
            'Select all rows on this page',
            'Select row 1',
            'Select row 2',
        ]);
        expect(
            labels(
                selectable(resource().data, {
                    rowLabel: (row) => String(row.name),
                }),
            ).slice(1),
        ).toEqual(['Select Mesa de roble', 'Select Silla']);
    });

    it('has nothing to select without rows', () => {
        const { wrapper } = selectable([]);

        expect(wrapper.find('tbody td').attributes('colspan')).toBe('8');
        expect(all(wrapper).attributes('disabled')).toBeDefined();
    });

    it('is not a column the view menu can hide', async () => {
        const { wrapper } = selectable();

        await wrapper
            .find('button[aria-label="Toggle columns"]')
            .trigger('click');
        await vi.waitFor(() =>
            expect(
                document.querySelectorAll('[data-slot=command-item]'),
            ).toHaveLength(7),
        );
    });

    it.each([
        [
            'its button',
            'button[aria-label="Clear selection"]',
            'click',
            'thead',
        ],
        ['Escape in the bar', '#archive', 'keydown', 'thead'],
        ['Escape in the table', 'tbody [role=checkbox]', 'keydown', 'tbody'],
    ])(
        'clears with %s, keeping the focus',
        async (_, target, event, focused) => {
            const { wrapper } = selectable();

            await checks(wrapper)[1].trigger('click');
            wrapper.find<HTMLElement>(target).element.focus();
            await wrapper.find(target).trigger(event, { key: 'Escape' });
            await nextTick();

            expect(states(wrapper)).toEqual([
                'false',
                'false',
                'false',
                'false',
            ]);
            expect(bar(wrapper).exists()).toBe(false);
            expect(document.activeElement).toBe(
                wrapper.find(`${focused} [role=checkbox]`).element,
            );
        },
    );

    it('keeps the selection on other keys and on an Escape already used', async () => {
        const { wrapper } = selectable();

        await checks(wrapper)[1].trigger('click');
        await wrapper.find('#archive').trigger('keydown', { key: 'a' });

        const used = new KeyboardEvent('keydown', {
            key: 'Escape',
            bubbles: true,
            cancelable: true,
        });
        used.preventDefault();
        wrapper.find('#archive').element.dispatchEvent(used);
        document.body.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }),
        );
        await nextTick();

        expect(bar(wrapper).exists()).toBe(true);
    });
});

describe('DataTable while loading', () => {
    it('marks the table busy and dims its rows until the response', async () => {
        const { wrapper, table } = render();
        const root = () => wrapper.find('[data-slot=data-table]');
        const body = () => wrapper.find('tbody');

        expect(root().attributes('aria-busy')).toBeUndefined();
        expect(body().classes()).not.toContain('opacity-50');

        table.setPageIndex(1);
        const options = inertia.get.mock.calls.at(-1)![2];
        options.onStart();

        await vi.waitFor(() =>
            expect(root().attributes('aria-busy')).toBe('true'),
        );
        expect(body().classes()).toContain('opacity-50');

        options.onFinish();
        await nextTick();

        expect(root().attributes('aria-busy')).toBeUndefined();
        expect(body().classes()).not.toContain('opacity-50');
    });
});

describe('DataTableViewOptions', () => {
    function view(products: DataTableResource = resource()) {
        const captured: { table?: VueTable<DataTableFeatures, DataTableRow> } =
            {};
        const Page = defineComponent({
            setup() {
                const { table } = useDataTable(() => products, {
                    only: ['products'],
                });
                captured.table = table;

                return () =>
                    h('div', [
                        h(DataTableViewOptions, { table }),
                        h(DataTable, { table }),
                    ]);
            },
        });

        return {
            wrapper: mount(Page, { attachTo: document.body }),
            table: captured.table!,
        };
    }

    const items = () =>
        Array.from(
            document.querySelectorAll<HTMLElement>('[data-slot=command-item]'),
        );

    const item = (label: string) =>
        items().find((element) => element.textContent?.trim() === label)!;

    async function open(wrapper: ReturnType<typeof mount>) {
        await wrapper
            .find('button[aria-label="Toggle columns"]')
            .trigger('click');
        await vi.waitFor(() =>
            expect(
                document.querySelector('[data-slot=command-item]'),
            ).not.toBeNull(),
        );
    }

    const checks = () =>
        items().map((element) => [
            element.textContent?.trim(),
            element
                .querySelector('[data-slot=data-table-view-check]')
                ?.getAttribute('data-visible'),
        ]);

    it('lists every column with a check on the visible ones', async () => {
        const { wrapper, table } = view();

        table.getColumn('price')?.toggleVisibility(false);
        await open(wrapper);

        expect(checks()).toEqual([
            ['Name', 'true'],
            ['Category', 'true'],
            ['Price', 'false'],
            ['Featured', 'true'],
            ['Status', 'true'],
            ['Tags', 'true'],
            ['Released', 'true'],
        ]);
    });

    it('hides and shows a column without a visit', async () => {
        const { wrapper } = view();

        await open(wrapper);
        item('Category').click();
        await nextTick();

        expect(texts(wrapper, 'thead th')).not.toContain('Category');
        expect(wrapper.findAll('tbody tr')[0].findAll('td')).toHaveLength(6);

        item('Category').click();
        await nextTick();

        expect(texts(wrapper, 'thead th')).toContain('Category');
        expect(inertia.get).not.toHaveBeenCalled();
    });
});
