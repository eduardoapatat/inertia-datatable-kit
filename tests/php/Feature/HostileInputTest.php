<?php

declare(strict_types=1);

use Tests\Fixtures\Models\Product;
use Tests\TestCase;

/*
 * Whatever a client or a bot puts in the query string, in any parameter: the response is a 200
 * with the declared columns only, and input the database cannot take falls back to the default.
 */

beforeEach(function (): void {
    Product::factory()->create(['name' => 'ab', 'sku' => 'a%b', 'price' => 30, 'rating' => 4.5, 'featured' => true, 'status' => 'draft', 'priority' => 1, 'stock' => 1]);
    Product::factory()->create(['name' => 'ba', 'sku' => null, 'price' => null, 'rating' => null, 'featured' => null, 'status' => null, 'priority' => null, 'stock' => 1]);
    Product::factory()->create(['name' => 'c', 'sku' => '', 'price' => 45, 'rating' => 1.5, 'featured' => false, 'status' => 'active', 'priority' => 3, 'stock' => 1]);
});

dataset('hostile values', [
    'NUL byte' => ["a\0b"],
    'only a NUL byte' => ["\0"],
    'invalid UTF-8' => ["a\xFFb"],
    'truncated UTF-8' => ["a\xC3"],
    'overlong UTF-8' => ["\xC0\xAF"],
    'UTF-16 surrogate' => ["\xED\xA0\x80"],
    'emoji' => ['😀'],
    'right-to-left override' => ["\u{202E}ab"],
    'control characters' => ["a\x01\x1F\x7Fb"],
    'SQL injection' => ["' OR 1=1; DROP TABLE products; --"],
    'LIKE wildcards' => ['%_%'],
    'backslashes' => ['\\\\'],
    'huge' => [str_repeat('ab ', 5000)],
    'Arabic-Indic digits' => ['١٢٣'],
    'fullwidth digits' => ['１２'],
    'exponent' => ['1e3'],
    'infinity' => ['INF'],
    'hexadecimal' => ['0x10'],
    'JSON' => ['{"a":1}'],
    'separators only' => [' , - , '],
]);

// The second value says whether the kit reads it: a key with a NUL byte is cut by Symfony
// (filter[price][a\0b] arrives as filter[price]), so there the framework decides the meaning.
dataset('parameters', [
    'search' => [fn (string $value): array => ['search' => $value], true],
    'sort' => [fn (string $value): array => ['sort' => $value], true],
    'descending sort' => [fn (string $value): array => ['sort' => "-{$value}"], true],
    'per page' => [fn (string $value): array => ['per_page' => $value], true],
    'page' => [fn (string $value): array => ['page' => $value], true],
    'text filter' => [fn (string $value): array => ['filter' => ['name' => $value]], true],
    'empty flag' => [fn (string $value): array => ['filter' => ['sku' => ['empty' => $value]]], true],
    'number filter' => [fn (string $value): array => ['filter' => ['price' => $value]], true],
    'number bounds' => [fn (string $value): array => ['filter' => ['rating' => ['gte' => $value, 'lte' => $value]]], true],
    'boolean filter' => [fn (string $value): array => ['filter' => ['featured' => $value]], true],
    'option filter' => [fn (string $value): array => ['filter' => ['status' => $value]], true],
    'option list' => [fn (string $value): array => ['filter' => ['priority' => [$value]]], true],
    'date filter' => [fn (string $value): array => ['filter' => ['released_on' => $value]], true],
    'datetime bounds' => [fn (string $value): array => ['filter' => ['published_at' => ['gte' => $value, 'lte' => $value]]], true],
    'relation filter' => [fn (string $value): array => ['filter' => ['category.name' => $value]], true],
    'to-many filter' => [fn (string $value): array => ['filter' => ['tags.name' => [$value, 'empty' => $value]]], true],
    'computed filter' => [fn (string $value): array => ['filter' => ['score' => ['gte' => $value, 'empty' => $value]]], true],
    'relation sort' => [fn (string $value): array => ['sort' => "category.{$value}"], true],
    'filter key' => [fn (string $value): array => ['filter' => [$value => 'a']], false],
    'operator key' => [fn (string $value): array => ['filter' => ['price' => [$value => '1']]], false],
    'parameter name' => [fn (string $value): array => [$value => 'a'], false],
]);

/**
 * @param  array<string, mixed>  $query
 * @return array<string, mixed>
 */
function hostileGet(TestCase $test, array $query): array
{
    $json = $test->getJson('/inventory?'.http_build_query($query))->assertOk()->json();

    expect(array_keys($json))->toBe(['data', 'links', 'meta']);
    expect(array_keys($json['meta']['facets']))->toBe(['price', 'rating', 'featured', 'status', 'priority', 'released_on', 'published_at', 'tags.name', 'tags_count', 'score']);

    foreach ($json['data'] as $row) {
        expect(array_keys($row))->toBe(['id', 'name', 'sku', 'price', 'rating', 'featured', 'status', 'priority', 'released_on', 'published_at', 'category.name', 'tags.name', 'tags_count', 'score']);
    }

    return $json;
}

it('answers any value in any parameter', function (Closure $parameter, bool $readByTheKit, string $value): void {
    $json = hostileGet($this, $parameter($value));

    // Text the database cannot store (NUL, invalid UTF-8) is no value at all: the default.
    if ($readByTheKit && (str_contains($value, "\0") || ! mb_check_encoding($value, 'UTF-8'))) {
        $default = hostileGet($this, []);

        expect([$json['data'], $json['meta']['sort'], $json['meta']['filters'], $json['meta']['search']])
            ->toBe([$default['data'], $default['meta']['sort'], $default['meta']['filters'], $default['meta']['search']]);
    }
})->with('parameters')->with('hostile values');

it('answers parameters in shapes they do not take', function (array $query): void {
    $json = hostileGet($this, $query);
    $default = hostileGet($this, []);

    expect([$json['data'], $json['meta']['sort'], $json['meta']['filters'], $json['meta']['search']])
        ->toBe([$default['data'], $default['meta']['sort'], $default['meta']['filters'], $default['meta']['search']]);
})->with([
    'a list as the search' => [['search' => ['a', 'b']]],
    'a list as the sort' => [['sort' => ['name']]],
    'a list as the page' => [['page' => ['2']]],
    'a list as the per page' => [['per_page' => ['20']]],
    'a string as the filters' => [['filter' => 'name']],
    'a list of filters' => [['filter' => ['a', 'b']]],
    'a deep text filter' => [['filter' => ['name' => ['a' => ['b' => ['c' => 'd']]]]]],
    'a deep bound' => [['filter' => ['price' => ['gte' => ['1']]]]],
    'a deep option' => [['filter' => ['status' => [['draft']]]]],
    'a deep empty flag' => [['filter' => ['sku' => ['empty' => ['true']]]]],
    'a list as a boolean' => [['filter' => ['featured' => ['true']]]],
    'an operator on a text filter' => [['filter' => ['name' => ['gte' => 'a']]]],
    'an operator on a boolean' => [['filter' => ['featured' => ['gte' => '1']]]],
    'a deep day' => [['filter' => ['released_on' => ['gte' => ['2026-12-17']]]]],
    'a list of days' => [['filter' => ['published_at' => ['2026-12-17']]]],
    'a relation as nested keys' => [['filter' => ['category' => ['name' => 'a']]]],
    'relation paths that are not columns' => [['sort' => 'category.id,category.parent.name,.name,category.,manager.name']],
]);
