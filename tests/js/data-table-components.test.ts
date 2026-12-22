// @vitest-environment happy-dom
import type { VueTable } from '@tanstack/vue-table';
import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { defineComponent, h, nextTick } from 'vue';
import DataTable from '@/components/data-table/DataTable.vue';
import DataTableColumnHeader from '@/components/data-table/DataTableColumnHeader.vue';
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

beforeEach(() => {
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

    it('makes a sortable header a button and leaves the others as text', () => {
        const { wrapper } = render(sortable());

        expect(head(wrapper, 'Price').find('button').exists()).toBe(true);
        expect(
            head(wrapper, 'Price').find('button').attributes('data-direction'),
        ).toBe('none');
        expect(head(wrapper, 'Status').find('button').exists()).toBe(false);
        expect(head(wrapper, 'Price').attributes('aria-sort')).toBeUndefined();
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
