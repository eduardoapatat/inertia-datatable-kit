<?php

declare(strict_types=1);

use Tests\Fixtures\Models\Product;

/*
 * tests/js/fixtures/contract.json holds, for canonical query strings, the meta the table
 * answers. The Vue side's tests rebuild each query from its meta, so the frontend and this
 * contract cannot drift apart: a change here fails this test until the file is regenerated with
 * UPDATE_CONTRACT=1 composer test, and then fails the Vue tests until they follow.
 */

/**
 * Canonical: the query string the frontend writes for the state the table echoes. A request
 * that says the same in another way (?filter[price]=30) is not one.
 *
 * @return array<string, array{string, string|null}>
 */
function canonicalQueries(): array
{
    return [
        'defaults' => ['', null],
        'page' => ['page=2', null],
        'page size' => ['per_page=20', null],
        'sort' => ['sort=-price,name', null],
        'search' => ['search=mesa roja', null],
        'text' => ['filter[name]=mes', null],
        'number range' => ['filter[price][gte]=10&filter[price][lte]=50.5', null],
        'number lower bound' => ['filter[price][gte]=10', null],
        'one number' => ['filter[price][gte]=30&filter[price][lte]=30', null],
        'boolean' => ['filter[featured]=false', null],
        'options' => ['filter[status][]=draft&filter[status][]=active', null],
        'integer options' => ['filter[priority][]=1&filter[priority][]=3', null],
        'days' => ['filter[released_on][gte]=2026-12-01&filter[released_on][lte]=2026-12-15', null],
        'datetime days' => ['filter[published_at][lte]=2026-12-17', null],
        'empty' => ['filter[sku][empty]=true', null],
        'not empty' => ['filter[category.name][empty]=false', null],
        'range or empty' => ['filter[price][gte]=100&filter[price][empty]=true', null],
        'options or empty' => ['filter[status][]=draft&filter[status][empty]=true', null],
        'to-many options' => ['filter[tags.name][]=sale', null],
        'computed' => ['sort=tags_count&filter[tags_count][gte]=1', null],
        'everything' => ['per_page=20&sort=-released_on&search=a&filter[featured]=true&filter[priority][]=2', null],
        'named table' => ['inv_per_page=20&inv_sort=-price&inv_search=a&inv_filter[price][empty]=false&inv_filter[status][]=active', 'inv'],
    ];
}

it('keeps the contract the frontend is tested against', function (): void {
    Product::factory()->count(45)->create();
    $contract = [];

    foreach (canonicalQueries() as $case => [$query, $name]) {
        $meta = $this->getJson(($name === null ? '/inventory' : '/named-inventory').'?'.$query)->json('meta');

        $contract[] = [
            'case' => $case,
            'name' => $name,
            'query' => $query,
            'meta' => array_intersect_key($meta, array_flip(['current_page', 'per_page', 'sort', 'filters', 'search', 'columns', 'max_sorts', 'timezone'])),
        ];
    }

    $file = dirname(__DIR__, 2).'/js/fixtures/contract.json';
    $json = json_encode($contract, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR)."\n";

    if (getenv('UPDATE_CONTRACT') === '1') {
        file_put_contents($file, $json);
    }

    // Compared as data: the Vue side's formatter may lay the file out its own way.
    $saved = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

    expect($saved)->toBe(json_decode($json, true), 'The contract changed: regenerate tests/js/fixtures/contract.json with UPDATE_CONTRACT=1 composer test.');
});

it('answers each canonical query with the state it asked for', function (string $query, ?string $name): void {
    Product::factory()->count(45)->create();
    $meta = $this->getJson(($name === null ? '/inventory' : '/named-inventory').'?'.$query)->json('meta');
    parse_str($query, $parameters);
    $prefix = $name === null ? '' : "{$name}_";

    expect($meta['current_page'])->toBe((int) ($parameters["{$prefix}page"] ?? 1))
        ->and($meta['per_page'])->toBe((int) ($parameters["{$prefix}per_page"] ?? 10))
        ->and($meta['search'])->toBe($parameters["{$prefix}search"] ?? '')
        ->and(count($meta['sort']))->toBe(isset($parameters["{$prefix}sort"]) ? count(explode(',', (string) $parameters["{$prefix}sort"])) : 0)
        ->and(array_column($meta['filters'], 'id'))->toBe(array_keys((array) ($parameters["{$prefix}filter"] ?? [])));
})->with(canonicalQueries());
