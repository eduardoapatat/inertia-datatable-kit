import { describe, expect, it } from 'vite-plus/test';
import {
    queryFromState,
    addSort,
    queryString,
    removeSort,
    sortBy,
    stateFromMeta,
    updateSort,
    withTableQuery,
} from '@/lib/data-table';
import type { DataTableColumn, DataTableMeta } from '@/types/data-table';
import contract from './fixtures/contract.json';

interface ContractCase {
    case: string;
    name: string | null;
    query: string;
    meta: Pick<
        DataTableMeta,
        'current_page' | 'per_page' | 'sort' | 'filters' | 'search' | 'columns'
    >;
}

const columns: DataTableColumn[] = [
    {
        id: 'name',
        type: 'text',
        label: 'Name',
        sortable: true,
        searchable: true,
        filterable: true,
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
        id: 'featured',
        type: 'boolean',
        label: 'Featured',
        sortable: false,
        searchable: false,
        filterable: true,
    },
    {
        id: 'status',
        type: 'option',
        label: 'Status',
        sortable: true,
        searchable: false,
        filterable: true,
        options: [
            { value: 'a,b', label: 'With a comma' },
            { value: 'draft', label: 'Draft' },
        ],
    },
    {
        id: 'released_on',
        type: 'date',
        label: 'Released on',
        sortable: true,
        searchable: false,
        filterable: true,
    },
];

function state(overrides: Partial<ReturnType<typeof stateFromMeta>> = {}) {
    return {
        sorting: [],
        columnFilters: [],
        globalFilter: '',
        pagination: { pageIndex: 0, pageSize: 10 },
        ...overrides,
    };
}

describe('the query string of a state', () => {
    it('is empty for the default state', () => {
        expect(queryFromState(state(), columns)).toEqual([]);
    });

    it('writes the page from 1 and the page size only when kept', () => {
        const paged = state({ pagination: { pageIndex: 2, pageSize: 20 } });

        expect(queryFromState(paged, columns)).toEqual([['page', '3']]);
        expect(queryFromState(paged, columns, { keepPageSize: true })).toEqual([
            ['page', '3'],
            ['per_page', '20'],
        ]);
    });

    it('writes the sort as JSON:API', () => {
        const sorted = state({
            sorting: [
                { id: 'price', desc: true },
                { id: 'name', desc: false },
            ],
        });

        expect(queryFromState(sorted, columns)).toEqual([
            ['sort', '-price,name'],
        ]);
    });

    it('writes the search without the spaces around it', () => {
        expect(
            queryFromState(state({ globalFilter: '  mesa  ' }), columns),
        ).toEqual([['search', 'mesa']]);
        expect(queryFromState(state({ globalFilter: '   ' }), columns)).toEqual(
            [],
        );
    });

    it('writes each type of filter in its shape', () => {
        const filtered = state({
            columnFilters: [
                { id: 'name', value: { value: 'mes' } },
                { id: 'price', value: { value: [10, 0.0000001] } },
                { id: 'featured', value: { value: false } },
                { id: 'status', value: { value: ['a,b', 'draft'] } },
                {
                    id: 'released_on',
                    value: { value: [null, '2026-12-17'] },
                },
            ],
        });

        expect(queryFromState(filtered, columns)).toEqual([
            ['filter[name]', 'mes'],
            ['filter[price][gte]', '10'],
            ['filter[price][lte]', '0.0000001'],
            ['filter[featured]', 'false'],
            ['filter[status][]', 'a,b'],
            ['filter[status][]', 'draft'],
            ['filter[released_on][lte]', '2026-12-17'],
        ]);
    });

    it('writes empty next to a value or alone', () => {
        const filtered = state({
            columnFilters: [
                { id: 'price', value: { value: [100, null], empty: true } },
                { id: 'status', value: { value: null, empty: false } },
            ],
        });

        expect(queryFromState(filtered, columns)).toEqual([
            ['filter[price][gte]', '100'],
            ['filter[price][empty]', 'true'],
            ['filter[status][empty]', 'false'],
        ]);
    });

    it('leaves out filters without a value and unknown columns', () => {
        const filtered = state({
            columnFilters: [
                { id: 'name', value: { value: '  ' } },
                { id: 'price', value: { value: [null, null] } },
                { id: 'status', value: { value: [] } },
                { id: 'missing', value: { value: 'x' } },
            ],
        });

        expect(queryFromState(filtered, columns)).toEqual([]);
    });

    it('prefixes every parameter of a named table', () => {
        const named = state({
            pagination: { pageIndex: 1, pageSize: 10 },
            sorting: [{ id: 'price', desc: false }],
            columnFilters: [{ id: 'featured', value: { value: true } }],
        });

        expect(queryFromState(named, columns, { name: 'inv' })).toEqual([
            ['inv_page', '2'],
            ['inv_sort', 'price'],
            ['inv_filter[featured]', 'true'],
        ]);
    });
});

describe('the contract with the backend', () => {
    it.each(contract as ContractCase[])(
        'rebuilds the query of "$case" from its meta',
        ({ name, query, meta }) => {
            const pairs = queryFromState(stateFromMeta(meta), meta.columns, {
                name: name ?? undefined,
                keepPageSize: /(^|&)(\w+_)?per_page=/.test(query),
            });

            expect(
                pairs.map(([key, value]) => `${key}=${value}`).join('&'),
            ).toBe(query);
        },
    );
});

describe('the URL of a new state', () => {
    it('replaces the table parameters and keeps the rest', () => {
        expect(
            withTableQuery(
                '/products?tab=2&page=4&filter[status][]=draft&other_page=3',
                [['sort', '-price']],
            ),
        ).toBe('/products?tab=2&other_page=3&sort=-price');
    });

    it('only replaces the parameters of its own table', () => {
        expect(
            withTableQuery(
                '/?page=2&inv_page=3&inv_filter[price][gte]=1',
                [['inv_search', 'a b']],
                'inv',
            ),
        ).toBe('/?page=2&inv_search=a%20b');
    });

    it('drops the question mark when nothing is left', () => {
        expect(withTableQuery('/products?page=2', [])).toBe('/products');
    });

    it('keeps the brackets readable and encodes the values', () => {
        expect(
            queryString([
                ['sort', '-price,name'],
                ['filter[status][]', 'a,b'],
            ]),
        ).toBe('sort=-price,name&filter[status][]=a,b');
        expect(queryString([['filter[name]', 'a&b=c #1']])).toBe(
            'filter[name]=a%26b%3Dc%20%231',
        );
    });
});

describe('sorting from a header', () => {
    const name = { id: 'name', desc: false };
    const price = { id: 'price', desc: true };

    it('puts the chosen column first', () => {
        expect(sortBy([], 'price', true)).toEqual([price]);
        expect(sortBy([name], 'price', true)).toEqual([price, name]);
    });

    it('moves a column to the front with its new direction', () => {
        expect(sortBy([name, price], 'price', false)).toEqual([
            { id: 'price', desc: false },
            name,
        ]);
        expect(
            sortBy([name, price, { id: 'stock', desc: false }], 'stock', true),
        ).toEqual([{ id: 'stock', desc: true }, name, price]);
    });

    it('removes a column chosen again in the same direction', () => {
        expect(sortBy([name, price], 'price', true)).toEqual([name]);
        expect(sortBy([name, price], 'name', false)).toEqual([price]);
        expect(sortBy([price], 'price', true)).toEqual([]);
    });
});

describe('the sort menu', () => {
    const sortable = ['name', 'price', 'stock'];
    const name = { id: 'name', desc: false };
    const price = { id: 'price', desc: true };

    it('adds the first sortable column not in use, ascending, at the end', () => {
        expect(addSort([], sortable, 3)).toEqual([name]);
        expect(addSort([name], sortable, 3)).toEqual([
            name,
            { id: 'price', desc: false },
        ]);
        expect(addSort([price], sortable, 3)).toEqual([price, name]);
    });

    it('adds nothing at the limit or without columns left', () => {
        expect(addSort([name, price], sortable, 2)).toEqual([name, price]);
        expect(
            addSort([name, price, { id: 'stock', desc: false }], sortable, 5),
        ).toHaveLength(3);
        expect(addSort([], [], 3)).toEqual([]);
    });

    it('changes a sort in its place', () => {
        expect(updateSort([name, price], 'name', { desc: true })).toEqual([
            { id: 'name', desc: true },
            price,
        ]);
        expect(updateSort([name, price], 'price', { id: 'stock' })).toEqual([
            name,
            { id: 'stock', desc: true },
        ]);
    });

    it('never leaves a column twice', () => {
        expect(updateSort([name, price], 'price', { id: 'name' })).toEqual([
            { id: 'name', desc: true },
        ]);
    });

    it('removes one sort', () => {
        expect(removeSort([name, price], 'name')).toEqual([price]);
        expect(removeSort([name], 'stock')).toEqual([name]);
    });
});
