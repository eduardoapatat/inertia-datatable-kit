<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\Fixtures\Models\Category;
use Tests\Fixtures\Models\Product;
use Tests\Fixtures\Models\Tag;

/*
 * A randomized differential test of everything at once: seeded rows and query strings, valid
 * and invalid, against an in-memory model of the contract written from AGENTS.md, not from the
 * code. Every seed is fixed, so a failure names a seed and a query that reproduce it.
 */

const INVENTORY_COLUMNS = [
    'name' => 'text', 'sku' => 'text', 'price' => 'number', 'rating' => 'number',
    'featured' => 'boolean', 'status' => 'option', 'priority' => 'option',
    'released_on' => 'date', 'published_at' => 'datetime', 'category.name' => 'text', 'tags.name' => 'option',
    // Computed by the table's query: withCount('tags') and priority * 10 + stock.
    'tags_count' => 'number', 'score' => 'number',
];

// Columns of a to-many relation: their cell is a list.
const INVENTORY_LISTS = ['tags.name'];

const INVENTORY_SORTABLE = ['name', 'price', 'rating', 'featured', 'status', 'priority', 'released_on', 'published_at', 'category.name', 'tags_count', 'score'];

const INVENTORY_FACETED = ['price', 'rating', 'featured', 'status', 'priority', 'released_on', 'published_at', 'tags.name', 'tags_count', 'score'];

const INVENTORY_OPTIONS = [
    'status' => ['draft' => 'Draft', 'active' => 'Active', 'archived' => 'Archived'],
    'priority' => [1 => 'High', 2 => 'Medium', 3 => 'Low'],
    'tags.name' => ['sale' => 'Sale', 'eco' => 'Eco', 'new' => 'New'],
];

const INVENTORY_PER_PAGE_OPTIONS = [10, 20, 30, 50];

/**
 * @template T
 *
 * @param  list<T>  $values
 * @return T
 */
function inventoryPick(Randomizer $random, array $values): mixed
{
    return $values[$random->getInt(0, count($values) - 1)];
}

function inventoryChance(Randomizer $random, int $percent): bool
{
    return $random->getInt(1, 100) <= $percent;
}

/**
 * Only lowercase letters in the sortable text columns: every collation orders them alike. A
 * product may have no category, or one without a name or with a blank one.
 *
 * @return list<array<string, mixed>>
 */
function inventoryRows(Randomizer $random, int $count): array
{
    $rows = [];
    $categories = [];

    foreach ([null, '', 'a', 'ab', 'b', 'ba', 'c', 'cab'] as $name) {
        $categories[Category::query()->create(['name' => $name])->getKey()] = $name;
    }

    // "old" is not a declared option; one tag has no name.
    $tags = [];

    foreach (['sale', 'eco', 'new', 'old', null] as $name) {
        $tags[Tag::query()->create(['name' => $name])->getKey()] = $name;
    }

    for ($i = 0; $i < $count; $i++) {
        $attributes = [
            'name' => inventoryPick($random, ['a', 'aa', 'ab', 'abc', 'b', 'ba', 'bca', 'c', 'cab', 'cc']),
            'sku' => inventoryPick($random, [null, '', 'AB-1', 'ab_1', 'a%b', 'x\\y', "o'neil", 'ABC', 'b c', '100', '30.5', 'Draft']),
            'price' => inventoryPick($random, [null, 0, 5, 30, 45, 100, 120, 2147483647]),
            'rating' => inventoryPick($random, [null, 0.0, 1.5, 3.0, 4.5, 9.9]),
            'featured' => inventoryPick($random, [null, true, false]),
            'status' => inventoryPick($random, [null, 'draft', 'active', 'archived']),
            'priority' => inventoryPick($random, [null, 1, 2, 3]),
            'stock' => $random->getInt(0, 2),
            'cost' => inventoryPick($random, [60, 2000]),
            'shelf' => inventoryPick($random, [null, '10', '20']),
            'released_on' => inventoryPick($random, [null, '2026-01-31', '2026-02-01', '2026-02-28', '2026-12-17', '2027-01-01']),
            'published_at' => inventoryPick($random, [null, '2026-12-16 23:59:59', '2026-12-17 00:00:00', '2026-12-17 12:30:00', '2026-12-17 23:59:59', '2026-12-18 00:00:00', '2027-01-01 08:00:00']),
            'category_id' => inventoryPick($random, [null, ...array_keys($categories)]),
        ];

        $id = Product::query()->create($attributes)->getKey();
        $names = [];

        // Up to three tags, the same one maybe twice.
        for ($n = $random->getInt(0, 3); $n > 0; $n--) {
            $tag = inventoryPick($random, array_keys($tags));
            DB::table('product_tag')->insert(['product_id' => $id, 'tag_id' => $tag]);
            $names[] = $tags[$tag];
        }

        $rows[] = ['id' => $id] + $attributes + [
            'category.name' => $attributes['category_id'] === null ? null : $categories[$attributes['category_id']],
            // The declared options in their order, then the unknown ones.
            'tags.name' => [...array_values(array_intersect(['sale', 'eco', 'new'], $names)), ...(in_array('old', $names, true) ? ['old'] : [])],
            'tags_count' => count($names),
            'score' => $attributes['priority'] === null ? null : $attributes['priority'] * 10 + $attributes['stock'],
        ];
    }

    return $rows;
}

/**
 * @return array<string, mixed>
 */
function inventoryQuery(Randomizer $random): array
{
    $query = [];

    if (inventoryChance($random, 40)) {
        $query['per_page'] = inventoryPick($random, ['10', '20', '30', '50', '7', '0', '-1', 'abc', '1.5', '']);
    }

    if (inventoryChance($random, 50)) {
        $query['page'] = inventoryPick($random, ['1', '2', '3', '4', '5', '99', '0', '-2', 'x', '1.5']);
    }

    if (inventoryChance($random, 70)) {
        $items = [];

        for ($i = $random->getInt(1, 5); $i > 0; $i--) {
            $items[] = inventoryPick($random, ['', '-']).inventoryPick($random, [...INVENTORY_SORTABLE, 'sku', 'stock', 'id', 'nope', '']);
        }

        $query['sort'] = implode(inventoryPick($random, [',', ', ', ' , ']), $items);
    }

    if (inventoryChance($random, 45)) {
        $words = [];

        for ($i = $random->getInt(1, inventoryChance($random, 10) ? 13 : 3); $i > 0; $i--) {
            $words[] = inventoryPick($random, [
                'a', 'ab', 'b', 'ba', 'c', 'abc', 'AB', '%', '_', '\\', '-', "o'", '30', '30.0', '0045', '4.5',
                '1.50', '100', '2147483647', '-0', '1e3', 'draft', 'dra', 'act', 'arch', 'ive', 'high', 'med',
                'low', 'w', 'zzz', 'ft',
            ]);
        }

        $query['search'] = inventoryPick($random, ['', ' ']).implode(inventoryPick($random, [' ', '  ', "\t"]), $words).inventoryPick($random, ['', ' ']);
    }

    if (inventoryChance($random, 3)) {
        $query['search'] = str_repeat('ab ', 50).'cab';
    }

    $filters = [];

    foreach ([...array_keys(INVENTORY_COLUMNS), 'stock', 'shelf'] as $id) {
        if (inventoryChance($random, 30)) {
            $filters[$id] = inventoryFilterValue($random, $id);
        }
    }

    if ($filters !== []) {
        $query['filter'] = $filters;
    }

    // Shapes the parameters cannot take.
    foreach (['page' => ['2'], 'sort' => ['name'], 'search' => ['a'], 'filter' => 'name'] as $key => $value) {
        if (inventoryChance($random, 3)) {
            $query[$key] = $value;
        }
    }

    return $query;
}

function inventoryFilterValue(Randomizer $random, string $id): mixed
{
    $empty = fn (): string => inventoryPick($random, ['true', 'false', '1', '0', 'yes', '']);
    $texts = ['a', 'b', 'ab', 'AB', 'c', 'ca', '%', '_', '\\', '-1', '30', "o'n", '  ba ', ' ', 'zz', str_repeat('a', 150), 'B C'];
    $numbers = [
        '0', '5', '30', '45', '100', '120', '1.5', '4.5', '9.9', '30.0', '0045', '-0', '-5', '2147483647', '2147483648',
        'abc', '1e3', '', ' 30 ', '30.', '+30', '0x1A', '99999999999999999999', '30.000000000000001', '4.4999999999999999',
    ];
    $options = [
        'status' => ['draft', 'active', 'archived', 'deleted', 'Draft', ' draft ', ''],
        'tags.name' => ['sale', 'eco', 'new', 'old', 'Sale', ' eco ', ''],
        'priority' => ['1', '2', '3', '4', '1.0', '01', ' 2 ', ''],
    ];

    $days = [
        '2026-12-17', '2026-12-16', '2026-12-18', '2026-02-01', '2026-01-31', '2027-01-01', '2024-02-29', ' 2026-12-17 ',
        '2026-02-29', '2026-02-30', '2026-13-01', '17-12-2026', '2026-12-17T10:00', '', 'today',
    ];

    switch (INVENTORY_COLUMNS[$id] ?? 'text') {
        case 'date':
        case 'datetime':
            if (inventoryChance($random, 40)) {
                return inventoryPick($random, $days);
            }

            $range = [];

            foreach (['gte', 'lte', 'gt', 'empty'] as $key) {
                if (inventoryChance($random, 50)) {
                    $range[$key] = $key === 'empty' ? $empty() : inventoryPick($random, $days);
                }
            }

            return $range === [] ? ['gte' => '2026-12-17'] : $range;
        case 'number':
            if (inventoryChance($random, 40)) {
                return inventoryPick($random, $numbers);
            }

            $range = [];

            foreach (['gte', 'lte', 'gt', 'empty'] as $key) {
                if (inventoryChance($random, 50)) {
                    $range[$key] = $key === 'empty' ? $empty() : inventoryPick($random, $numbers);
                }
            }

            return $range === [] ? ['lte' => '100'] : $range;
        case 'boolean':
            return inventoryChance($random, 70)
                ? inventoryPick($random, ['true', 'false', '1', '0', 'yes', 'TRUE', ''])
                : ['empty' => $empty()];
        case 'option':
            if (inventoryChance($random, 35)) {
                return inventoryPick($random, $options[$id]);
            }

            $list = [];

            for ($i = $random->getInt(0, 3); $i > 0; $i--) {
                $list[] = inventoryPick($random, $options[$id]);
            }

            return inventoryChance($random, 50) || $list === [] ? [...$list, 'empty' => $empty()] : $list;
        default:
            return match ($random->getInt(1, 4)) {
                1 => ['empty' => $empty()],
                2 => [inventoryPick($random, $texts)],
                default => inventoryPick($random, $texts),
            };
    }
}

// The contract, from AGENTS.md: what the server must do with a parsed query string.

function inventoryPositive(mixed $value): ?int
{
    return is_string($value) && preg_match('/^[1-9]\d{0,8}$/', $value) === 1 ? (int) $value : null;
}

function inventoryText(mixed $value): ?string
{
    if (! is_string($value) || str_contains($value, "\0") || ! mb_check_encoding($value, 'UTF-8')) {
        return null;
    }

    $text = trim(mb_substr(trim($value), 0, 100));

    return $text === '' ? null : $text;
}

function inventoryBoolean(mixed $value): ?bool
{
    return match (is_string($value) ? trim($value) : null) {
        'true', '1' => true,
        'false', '0' => false,
        default => null,
    };
}

function inventoryNumber(mixed $value): int|float|null
{
    if (! is_string($value)) {
        return null;
    }

    $text = trim($value);
    [$integerPart, $fraction] = explode('.', ltrim($text, '-')) + [1 => ''];
    $significantDigits = strlen(ltrim($integerPart.rtrim($fraction, '0'), '0'));

    return strlen($text) <= 20 && preg_match('/^-?\d+(\.\d+)?$/', $text) === 1 && $significantDigits <= 15 ? $text + 0 : null;
}

/**
 * @return array{int|float|null, int|float|null}|null
 */
function inventoryRange(mixed $raw): ?array
{
    if (is_string($raw)) {
        $number = inventoryNumber($raw);

        return $number === null ? null : [$number, $number];
    }

    if (! is_array($raw)) {
        return null;
    }

    $min = inventoryNumber($raw['gte'] ?? null);
    $max = inventoryNumber($raw['lte'] ?? null);

    if ($min === null && $max === null) {
        return null;
    }

    return $min !== null && $max !== null && $min > $max ? [$max, $min] : [$min, $max];
}

function inventoryDay(mixed $value): ?string
{
    $text = is_string($value) ? trim($value) : '';

    return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $text, $parts) === 1 && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $text : null;
}

/**
 * @return array{?string, ?string}|null
 */
function inventoryDays(mixed $raw): ?array
{
    if (is_string($raw)) {
        $day = inventoryDay($raw);

        return $day === null ? null : [$day, $day];
    }

    if (! is_array($raw)) {
        return null;
    }

    [$from, $to] = [inventoryDay($raw['gte'] ?? null), inventoryDay($raw['lte'] ?? null)];

    if ($from === null && $to === null) {
        return null;
    }

    return $from !== null && $to !== null && $from > $to ? [$to, $from] : [$from, $to];
}

/**
 * @return list<int|string>|null
 */
function inventoryOptions(string $id, mixed $raw): ?array
{
    $requested = match (true) {
        is_string($raw) => [$raw],
        is_array($raw) => array_filter($raw, fn (mixed $value, int|string $key): bool => is_int($key) && is_string($value), ARRAY_FILTER_USE_BOTH),
        default => [],
    };
    $requested = array_map(trim(...), $requested);
    $values = [];

    foreach (INVENTORY_OPTIONS[$id] as $value => $label) {
        if (in_array((string) $value, $requested, true)) {
            $values[] = $value;
        }
    }

    return $values === [] ? null : $values;
}

/**
 * @param  array<string, mixed>  $query
 * @return array{per_page: int, page: int, sort: list<array{id: string, desc: bool}>, search: string, words: list<string>, filters: list<array<string, mixed>>}
 */
function inventoryState(array $query): array
{
    $sort = [];

    if (is_string($query['sort'] ?? null)) {
        foreach (explode(',', $query['sort']) as $part) {
            $part = trim($part);
            $desc = str_starts_with($part, '-');
            $id = trim($desc ? substr($part, 1) : $part);

            if (count($sort) < 3 && in_array($id, INVENTORY_SORTABLE, true) && ! isset($sort[$id])) {
                $sort[$id] = ['id' => $id, 'desc' => $desc];
            }
        }
    }

    $search = inventoryText($query['search'] ?? null) ?? '';
    $words = array_slice(array_values(array_unique(preg_split('/\s+/u', mb_strtolower($search), -1, PREG_SPLIT_NO_EMPTY) ?: [])), 0, 10);

    $filters = [];
    $requested = is_array($query['filter'] ?? null) ? $query['filter'] : [];

    foreach (INVENTORY_COLUMNS as $id => $type) {
        $raw = $requested[$id] ?? null;
        $empty = is_array($raw) ? inventoryBoolean($raw['empty'] ?? null) : null;
        $value = match ($type) {
            'text' => inventoryText($raw),
            'number' => inventoryRange($raw),
            'boolean' => inventoryBoolean($raw),
            'option' => inventoryOptions($id, $raw),
            'date', 'datetime' => inventoryDays($raw),
        };

        if ($value !== null || $empty !== null) {
            $filters[] = ['id' => $id, 'value' => $value] + ($empty !== null ? ['empty' => $empty] : []);
        }
    }

    $perPage = inventoryPositive($query['per_page'] ?? null);

    return [
        'per_page' => in_array($perPage, INVENTORY_PER_PAGE_OPTIONS, true) ? $perPage : 10,
        'page' => inventoryPositive($query['page'] ?? null) ?? 1,
        'sort' => array_values($sort),
        'search' => $search,
        'words' => $words,
        'filters' => $filters,
    ];
}

function inventoryContains(mixed $haystack, string $needle): bool
{
    return is_string($haystack) && str_contains(mb_strtolower($haystack), mb_strtolower($needle));
}

/**
 * @param  array<string, mixed>  $row
 * @param  array<string, mixed>  $filter
 */
function inventoryMatchesFilter(array $row, array $filter): bool
{
    $id = $filter['id'];
    $cell = $row[$id];
    $isList = in_array($id, INVENTORY_LISTS, true);
    $isEmpty = $isList ? $cell === [] : $cell === null || (INVENTORY_COLUMNS[$id] === 'text' && $cell === '');
    $value = $filter['value'];
    $empty = $filter['empty'] ?? null;

    if ($value === null) {
        return $empty ? $isEmpty : ! $isEmpty;
    }

    $matches = match (INVENTORY_COLUMNS[$id]) {
        'text' => inventoryContains($cell, $value),
        'number' => $cell !== null && ($value[0] === null || $cell >= $value[0]) && ($value[1] === null || $cell <= $value[1]),
        'boolean' => $cell === $value,
        // A list matches when some of its values is one of them.
        'option' => $isList ? array_intersect($cell, $value) !== [] : $cell !== null && in_array($cell, $value, true),
        // The day of the value, in UTC like the app and the table.
        'date', 'datetime' => $cell !== null && ($value[0] === null || substr($cell, 0, 10) >= $value[0]) && ($value[1] === null || substr($cell, 0, 10) <= $value[1]),
    };

    return match ($empty) {
        true => $matches || $isEmpty,
        false => $matches && ! $isEmpty,
        null => $matches,
    };
}

/**
 * @param  array<string, mixed>  $row
 */
function inventoryMatchesWord(array $row, string $word): bool
{
    $number = inventoryNumber($word);

    foreach (['name', 'sku', 'category.name'] as $id) {
        if (inventoryContains($row[$id], $word)) {
            return true;
        }
    }

    foreach (['price', 'rating', 'tags_count'] as $id) {
        if ($number !== null && $row[$id] !== null && $row[$id] == $number) {
            return true;
        }
    }

    foreach (INVENTORY_OPTIONS as $id => $labels) {
        foreach ((array) $row[$id] as $value) {
            if (isset($labels[$value]) && str_contains(mb_strtolower($labels[$value]), $word)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * The table's own query, the filters (but the one of $except) and every word of the search.
 *
 * @param  array<string, mixed>  $row
 * @param  array<string, mixed>  $state
 */
function inventoryKeeps(array $row, array $state, ?string $except = null): bool
{
    if (! ($row['stock'] > 0 || $row['cost'] > 1000)) {
        return false;
    }

    foreach ($state['filters'] as $filter) {
        if ($filter['id'] !== $except && ! inventoryMatchesFilter($row, $filter)) {
            return false;
        }
    }

    foreach ($state['words'] as $word) {
        if (! inventoryMatchesWord($row, $word)) {
            return false;
        }
    }

    return true;
}

/**
 * Each facet over the rows of every filter but its column's own.
 *
 * @param  list<array<string, mixed>>  $rows
 * @param  array<string, mixed>  $state
 * @return array<string, mixed>
 */
function inventoryFacets(array $rows, array $state): array
{
    $facets = [];

    foreach (INVENTORY_FACETED as $id) {
        $cells = array_column(array_filter($rows, fn (array $row): bool => inventoryKeeps($row, $state, $id)), $id);
        $type = INVENTORY_COLUMNS[$id];

        if (in_array($type, ['number', 'date', 'datetime'], true)) {
            // The day of an instant in UTC, the zone of the app and the table.
            $values = array_map(fn (mixed $cell): mixed => $type === 'number' ? $cell : substr($cell, 0, 10), array_filter($cells, fn (mixed $cell): bool => $cell !== null));
            $facets[$id] = ['min' => $values === [] ? null : min($values), 'max' => $values === [] ? null : max($values), 'empty' => count($cells) - count($values)];

            continue;
        }

        $values = $type === 'boolean' ? [true, false] : array_keys(INVENTORY_OPTIONS[$id]);
        // A list counts once in each value it has, and as empty without values.
        $has = fn (mixed $cell, mixed $value): bool => is_array($cell) ? in_array($value, $cell, true) : $cell === $value;
        $facets[$id] = [
            ...array_map(fn (mixed $value): array => ['value' => $value, 'count' => count(array_filter($cells, fn (mixed $cell): bool => $has($cell, $value)))], $values),
            ['value' => null, 'count' => count(array_filter($cells, fn (mixed $cell): bool => $cell === null || $cell === []))],
        ];
    }

    return $facets;
}

/**
 * @param  list<array<string, mixed>>  $rows
 * @param  array<string, mixed>  $state
 * @return array{total: int, last_page: int, page: int, rows: list<array<string, mixed>>}
 */
function inventoryExpected(array $rows, array $state, ?int $page = null): array
{
    $rows = array_values(array_filter($rows, fn (array $row): bool => inventoryKeeps($row, $state)));

    $sort = $state['sort'];
    usort($rows, function (array $a, array $b) use ($sort): int {
        foreach ($sort as $item) {
            [$x, $y] = [$a[$item['id']], $b[$item['id']]];

            if ($x === null || $y === null) {
                if ($x !== $y) {
                    return $x === null ? 1 : -1;
                }

                continue;
            }

            $order = is_string($x) && is_string($y) ? strcmp($x, $y) <=> 0 : $x <=> $y;

            if ($order !== 0) {
                return $item['desc'] ? -$order : $order;
            }
        }

        return ($sort[0]['desc'] ?? false) ? $b['id'] <=> $a['id'] : $a['id'] <=> $b['id'];
    });

    $total = count($rows);
    $lastPage = max(1, (int) ceil($total / $state['per_page']));
    $page = min($page ?? $state['page'], $lastPage);
    $slice = array_slice($rows, ($page - 1) * $state['per_page'], $state['per_page']);

    return [
        'total' => $total,
        'last_page' => $lastPage,
        'page' => $page,
        'rows' => array_map(fn (array $row): array => [
            ...array_intersect_key($row, ['id' => true] + INVENTORY_COLUMNS),
            'published_at' => $row['published_at'] === null ? null : str_replace(' ', 'T', $row['published_at']).'Z',
        ], $slice),
    ];
}

/**
 * The state a frontend rebuilds from meta and sends back, with numbers written as JavaScript does.
 *
 * @param  array<string, mixed>  $meta
 * @return array<string, mixed>
 */
function inventoryQueryFromMeta(array $meta): array
{
    $number = fn (int|float|null $value): ?string => match (true) {
        $value === null => null,
        is_float($value) && floor($value) === $value && abs($value) < 1e21 => sprintf('%.0f', $value),
        default => (string) json_encode($value),
    };

    $query = ['page' => (string) $meta['current_page'], 'per_page' => (string) $meta['per_page']];

    if ($meta['sort'] !== []) {
        $query['sort'] = implode(',', array_map(fn (array $item): string => ($item['desc'] ? '-' : '').$item['id'], $meta['sort']));
    }

    if ($meta['search'] !== '') {
        $query['search'] = $meta['search'];
    }

    foreach ($meta['filters'] as $filter) {
        $value = $filter['value'];
        $param = match (true) {
            $value === null => [],
            INVENTORY_COLUMNS[$filter['id']] === 'number' => array_filter(['gte' => $number($value[0]), 'lte' => $number($value[1])], fn (?string $bound): bool => $bound !== null),
            in_array(INVENTORY_COLUMNS[$filter['id']], ['date', 'datetime'], true) => array_filter(['gte' => $value[0], 'lte' => $value[1]], fn (?string $day): bool => $day !== null),
            INVENTORY_COLUMNS[$filter['id']] === 'boolean' => $value ? 'true' : 'false',
            INVENTORY_COLUMNS[$filter['id']] === 'option' => array_map(fn (int|string $option): string => (string) $option, $value),
            default => $value,
        };

        if (isset($filter['empty'])) {
            expect($param)->toBeArray("A {$filter['id']} filter echoes both a single value and empty");
            $param['empty'] = $filter['empty'] ? 'true' : 'false';
        }

        $query['filter'][$filter['id']] = $param;
    }

    return $query;
}

/**
 * @return array<mixed>
 */
function inventoryJson(mixed $value): array
{
    return json_decode((string) json_encode([$value]), true)[0];
}

it('answers every query like the contract says, on any database', function (int $seed): void {
    $random = new Randomizer(new Mt19937($seed));
    $rows = inventoryRows($random, 45);

    for ($i = 0; $i < 15; $i++) {
        parse_str(http_build_query(inventoryQuery($random)), $query);
        $context = "seed {$seed}, query ".urldecode(http_build_query($query));
        $state = inventoryState($query);
        $expected = inventoryExpected($rows, $state);

        $json = $this->getJson('/inventory?'.http_build_query($query))->assertOk()->json();

        expect(array_keys($json))->toBe(['data', 'links', 'meta'], $context)
            ->and($json['data'])->toBe(inventoryJson($expected['rows']), $context)
            ->and([$json['meta']['total'], $json['meta']['last_page'], $json['meta']['current_page'], $json['meta']['per_page']])
            ->toBe([$expected['total'], $expected['last_page'], $expected['page'], $state['per_page']], $context)
            ->and($json['meta']['sort'])->toBe($state['sort'], $context)
            ->and($json['meta']['filters'])->toBe(inventoryJson($state['filters']), $context)
            ->and($json['meta']['search'])->toBe($state['search'], $context)
            ->and($json['meta']['facets'])->toBe(inventoryJson(inventoryFacets($rows, $state)), $context)
            ->and($json['meta']['per_page_options'])->toBe(INVENTORY_PER_PAGE_OPTIONS, $context)
            ->and($json['meta']['max_sorts'])->toBe(3, $context)
            ->and($json['meta']['timezone'])->toBe('UTC', $context);

        // The echo is the state the frontend keeps: sent back, it gives the same page and state.
        $again = $this->getJson('/inventory?'.http_build_query(inventoryQueryFromMeta($json['meta'])))->assertOk()->json();
        expect([$again['data'], $again['meta']['total'], $again['meta']['sort'], $again['meta']['filters'], $again['meta']['search']])
            ->toBe([$json['data'], $json['meta']['total'], $json['meta']['sort'], $json['meta']['filters'], $json['meta']['search']], "{$context} (sent back from meta)");

        // The pagination links keep the state and move one page.
        foreach (['next' => 1, 'prev' => -1] as $link => $step) {
            if ($json['links'][$link] !== null) {
                $linked = $this->getJson($json['links'][$link])->assertOk()->json('data');
                expect($linked)->toBe(inventoryJson(inventoryExpected($rows, $state, $expected['page'] + $step)['rows']), "{$context} ({$link} link)");
            }
        }

        // A named table takes its own prefixed parameters and ignores another table's ones.
        $named = array_combine(array_map(fn (string $key): string => "inv_{$key}", array_keys($query)), $query);
        parse_str(http_build_query($named + inventoryQuery($random)), $namedQuery);
        $other = $this->getJson('/named-inventory?'.http_build_query($namedQuery))->assertOk()->json();
        expect([$other['data'], $other['meta']['total'], $other['meta']['sort'], $other['meta']['filters'], $other['meta']['search'], $other['meta']['facets']])
            ->toBe([$json['data'], $json['meta']['total'], $json['meta']['sort'], $json['meta']['filters'], $json['meta']['search'], $json['meta']['facets']], "{$context} (named table)");
    }
})->with(range(1, 20));
