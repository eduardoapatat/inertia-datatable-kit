import { CalendarDate } from '@internationalized/date';
import { describe, expect, it } from 'vite-plus/test';
import {
    queryFromState,
    readHidden,
    rangeFromInputs,
    rangeLabel,
    addSort,
    calendarRange,
    dayRangeLabel,
    daysFromCalendar,
    facetChoices,
    filterFromChoices,
    queryString,
    removeSort,
    selectedChoices,
    sortBy,
    stateFromMeta,
    updateSort,
    visibilityKey,
    writeHidden,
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

describe('the faceted filter', () => {
    const status: DataTableColumn = {
        id: 'status',
        type: 'option',
        label: 'Status',
        sortable: false,
        searchable: false,
        filterable: true,
        options: [
            { value: 'draft', label: 'Draft' },
            { value: 'active', label: 'Active' },
            { value: 'archived', label: 'Archived' },
        ],
    };
    const rating: DataTableColumn = {
        ...status,
        id: 'rating',
        options: [
            { value: 1, label: 'One' },
            { value: 2, label: 'Two' },
        ],
    };
    const featured: DataTableColumn = {
        id: 'featured',
        type: 'boolean',
        label: 'Featured',
        sortable: false,
        searchable: false,
        filterable: true,
    };

    it('lists the declared options, or Yes and No, without counts when not faceted', () => {
        expect(facetChoices(status, undefined, undefined)).toEqual([
            { key: 'v:draft', label: 'Draft' },
            { key: 'v:active', label: 'Active' },
            { key: 'v:archived', label: 'Archived' },
        ]);
        expect(facetChoices(featured, undefined, undefined)).toEqual([
            { key: 'v:true', label: 'Yes' },
            { key: 'v:false', label: 'No' },
        ]);
    });

    it('counts each choice from its facet, and offers No value only when some row has none', () => {
        expect(
            facetChoices(
                status,
                [
                    { value: 'draft', count: 4 },
                    { value: 'active', count: 0 },
                    { value: 'archived', count: 2 },
                    { value: null, count: 3 },
                ],
                undefined,
            ),
        ).toEqual([
            { key: 'v:draft', label: 'Draft', count: 4 },
            { key: 'v:active', label: 'Active', count: 0 },
            { key: 'v:archived', label: 'Archived', count: 2 },
            { key: 'empty', label: 'No value', count: 3 },
        ]);
        expect(
            facetChoices(
                featured,
                [
                    { value: true, count: 5 },
                    { value: false, count: 1 },
                    { value: null, count: 0 },
                ],
                undefined,
            ).map((choice) => choice.key),
        ).toEqual(['v:true', 'v:false']);
        expect(
            facetChoices(rating, [{ value: 2, count: 7 }], undefined),
        ).toEqual([
            { key: 'v:1', label: 'One', count: 0 },
            { key: 'v:2', label: 'Two', count: 7 },
        ]);
    });

    it('keeps No value while it is selected, even without rows', () => {
        expect(
            facetChoices(status, [{ value: null, count: 0 }], {
                value: null,
                empty: true,
            }).at(-1),
        ).toEqual({ key: 'empty', label: 'No value', count: 0 });
        expect(
            facetChoices(featured, undefined, { value: true, empty: true }).at(
                -1,
            ),
        ).toEqual({ key: 'empty', label: 'No value' });
    });

    it('turns booleans into the contract: Yes, No, both, and No value', () => {
        const cases: [string[], unknown][] = [
            [[], undefined],
            [['v:true'], { value: true }],
            [['v:false'], { value: false }],
            [['v:true', 'v:false'], { value: null, empty: false }],
            [['empty'], { value: null, empty: true }],
            [['v:true', 'empty'], { value: true, empty: true }],
            [['v:false', 'empty'], { value: false, empty: true }],
            [['v:true', 'v:false', 'empty'], undefined],
        ];

        for (const [checked, filter] of cases) {
            expect(
                filterFromChoices(featured, checked),
                checked.join(),
            ).toEqual(filter);
        }
    });

    it('turns options into their values in declared order, typed, with No value', () => {
        expect(filterFromChoices(status, [])).toBeUndefined();
        expect(filterFromChoices(status, ['v:archived', 'v:draft'])).toEqual({
            value: ['draft', 'archived'],
        });
        expect(filterFromChoices(status, ['empty', 'v:active'])).toEqual({
            value: ['active'],
            empty: true,
        });
        expect(filterFromChoices(status, ['empty'])).toEqual({
            value: null,
            empty: true,
        });
        expect(filterFromChoices(rating, ['v:2'])).toEqual({ value: [2] });
    });

    it('reads back what it writes', () => {
        const checks: [DataTableColumn, string[]][] = [
            [featured, ['v:true']],
            [featured, ['v:false']],
            [featured, ['v:true', 'v:false']],
            [featured, ['empty']],
            [featured, ['v:false', 'empty']],
            [status, ['v:draft', 'v:archived']],
            [status, ['v:active', 'empty']],
            [status, ['empty']],
            [rating, ['v:1', 'v:2']],
        ];

        for (const [column, checked] of checks) {
            const filter = filterFromChoices(column, checked);

            expect(selectedChoices(column, filter), checked.join()).toEqual(
                checked,
            );
            expect(
                filterFromChoices(column, selectedChoices(column, filter)),
            ).toEqual(filter);
        }

        expect(selectedChoices(status, undefined)).toEqual([]);
    });
});

describe('the number range filter', () => {
    it('reads its two inputs as a range, a bound left empty as open', () => {
        expect(rangeFromInputs('10', '50')).toEqual([10, 50]);
        expect(rangeFromInputs('10', '')).toEqual([10, null]);
        expect(rangeFromInputs('', '50')).toEqual([null, 50]);
        expect(rangeFromInputs(' 1.5 ', '-2')).toEqual([-2, 1.5]);
        expect(rangeFromInputs('', '')).toBeNull();
        expect(rangeFromInputs('abc', '1e400')).toBeNull();
        expect(rangeFromInputs('0', '')).toEqual([0, null]);
    });

    it('labels a range by its bounds', () => {
        expect(rangeLabel([10, 50], 'en-US')).toBe('10 – 50');
        expect(rangeLabel([1250.5, null], 'en-US')).toBe('≥ 1,250.5');
        expect(rangeLabel([null, 0], 'en-US')).toBe('≤ 0');
        expect(rangeLabel([null, null], 'en-US')).toBe('');
    });
});

describe('the date range filter', () => {
    const day = (text: string) => {
        const [year, month, date] = text.split('-').map(Number);

        return new CalendarDate(year, month, date);
    };

    it('opens the calendar on the days a filter holds', () => {
        expect(calendarRange(['2026-12-01', '2026-12-17'])).toEqual({
            start: day('2026-12-01'),
            end: day('2026-12-17'),
        });
        expect(calendarRange(['2026-12-01', null])).toEqual({
            start: day('2026-12-01'),
            end: undefined,
        });
        expect(calendarRange(null)).toEqual({
            start: undefined,
            end: undefined,
        });
        expect(calendarRange(['2026-02-30', 'nope'])).toEqual({
            start: undefined,
            end: undefined,
        });
    });

    it('filters only once both ends are chosen', () => {
        expect(
            daysFromCalendar({
                start: day('2026-12-01'),
                end: day('2026-12-17'),
            }),
        ).toEqual(['2026-12-01', '2026-12-17']);
        expect(
            daysFromCalendar({
                start: day('2026-03-05'),
                end: day('2026-03-05'),
            }),
        ).toEqual(['2026-03-05', '2026-03-05']);
        expect(
            daysFromCalendar({ start: day('2026-12-01'), end: undefined }),
        ).toBe('incomplete');
        expect(
            daysFromCalendar({ start: undefined, end: undefined }),
        ).toBeNull();
        expect(daysFromCalendar(undefined)).toBeNull();
    });

    it('reads back the days it writes', () => {
        for (const range of [
            ['2026-12-01', '2026-12-17'],
            ['0999-01-09', '2026-12-31'],
            ['2028-02-29', '2028-02-29'],
        ] as [string, string][]) {
            expect(daysFromCalendar(calendarRange(range))).toEqual(range);
        }
    });

    it('labels the days without moving them, whatever the time zone', () => {
        expect(dayRangeLabel(['2026-12-01', '2026-12-17'], 'en-US')).toBe(
            'Dec 1, 2026 – Dec 17, 2026',
        );
        expect(dayRangeLabel(['2026-12-01', null], 'en-US')).toBe(
            '≥ Dec 1, 2026',
        );
        expect(dayRangeLabel([null, '2026-12-17'], 'en-US')).toBe(
            '≤ Dec 17, 2026',
        );
        expect(dayRangeLabel([null, null], 'en-US')).toBe('');
    });
});

describe('remembering hidden columns', () => {
    const ids = ['name', 'sku', 'price'];

    it('keys them by page and table, whatever the query string', () => {
        expect(visibilityKey('/products?page=2&sort=name', undefined)).toBe(
            'datatable:/products:table:hidden',
        );
        expect(visibilityKey('/products', 'inv')).toBe(
            'datatable:/products:inv:hidden',
        );
    });

    it('reads the hidden ids it wrote, and only known ones', () => {
        expect(
            readHidden(writeHidden({ sku: false, price: true }), ids),
        ).toEqual({
            sku: false,
        });
        expect(readHidden('["sku","gone"]', ids)).toEqual({ sku: false });
        expect(writeHidden({ name: true, sku: false, price: false })).toBe(
            '["sku","price"]',
        );
    });

    it('reads nothing from a missing, broken or foreign value', () => {
        for (const text of [
            null,
            '',
            '{',
            '{"sku":false}',
            '"sku"',
            '[1,null]',
        ]) {
            expect(readHidden(text, ids), String(text)).toBeNull();
        }

        expect(readHidden('[]', ids)).toEqual({});
    });
});
