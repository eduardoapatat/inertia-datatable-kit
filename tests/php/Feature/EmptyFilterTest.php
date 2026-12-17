<?php

declare(strict_types=1);

use Tests\Fixtures\Models\Product;

beforeEach(function (): void {
    Product::factory()->create(['name' => 'Lámpara', 'sku' => 'LA-1', 'price' => 30, 'featured' => true]);
    Product::factory()->create(['name' => 'Mesa', 'sku' => null, 'price' => 120, 'featured' => false]);
    Product::factory()->create(['name' => 'Silla', 'sku' => '', 'price' => null, 'featured' => null]);
    Product::factory()->create(['name' => 'Teclado', 'sku' => 'TE-1', 'price' => null, 'featured' => true]);
});

it('keeps only the rows without a value, or only those with one', function (string $query, array $expected, array $echo): void {
    $response = $this->getJson("/catalog?sort=name&{$query}");

    expect(names($response))->toBe($expected);
    $response->assertJsonPath('meta.filters', [$echo]);
})->with([
    'text without a value: null and blank' => ['filter[sku][empty]=true', ['Mesa', 'Silla'], ['id' => 'sku', 'value' => null, 'empty' => true]],
    'text with a value' => ['filter[sku][empty]=false', ['Lámpara', 'Teclado'], ['id' => 'sku', 'value' => null, 'empty' => false]],
    'number without a value' => ['filter[price][empty]=true', ['Silla', 'Teclado'], ['id' => 'price', 'value' => null, 'empty' => true]],
    'number with a value' => ['filter[price][empty]=false', ['Lámpara', 'Mesa'], ['id' => 'price', 'value' => null, 'empty' => false]],
    'boolean without a value' => ['filter[featured][empty]=true', ['Silla'], ['id' => 'featured', 'value' => null, 'empty' => true]],
    'boolean with a value' => ['filter[featured][empty]=false', ['Lámpara', 'Mesa', 'Teclado'], ['id' => 'featured', 'value' => null, 'empty' => false]],
    'one and zero, like a checkbox' => ['filter[price][empty]=1', ['Silla', 'Teclado'], ['id' => 'price', 'value' => null, 'empty' => true]],
]);

it('adds the rows without a value to a range with OR', function (): void {
    $response = $this->getJson('/catalog?sort=name&filter[price][gte]=100&filter[price][empty]=true');

    expect(names($response))->toBe(['Mesa', 'Silla', 'Teclado']);
    $response->assertJsonPath('meta.filters', [['id' => 'price', 'value' => [100, null], 'empty' => true]]);
});

it('keeps a range as it is next to empty=false', function (): void {
    $response = $this->getJson('/catalog?sort=name&filter[price][gte]=100&filter[price][empty]=false');

    expect(names($response))->toBe(['Mesa']);
    $response->assertJsonPath('meta.filters', [['id' => 'price', 'value' => [100, null], 'empty' => false]]);
});

// The OR of a column must not reach the other filters: (price >= 100 or price is null) and name like %a%.
it('keeps the OR of a column inside that column', function (): void {
    expect(names($this->getJson('/catalog?sort=name&filter[price][gte]=100&filter[price][empty]=true&filter[name]=e')))
        ->toBe(['Mesa', 'Teclado']);
});

it('ignores an empty flag that is not true or false', function (string $value): void {
    $this->getJson("/catalog?filter[sku][empty]={$value}")
        ->assertOk()
        ->assertJsonCount(4, 'data')
        ->assertJsonPath('meta.filters', []);
})->with(['yes', '', 'null', '2']);

it('ignores the empty flag on a column that is not filterable', function (): void {
    $this->getJson('/catalog?filter[rating][empty]=true')
        ->assertOk()
        ->assertJsonCount(4, 'data')
        ->assertJsonPath('meta.filters', []);
});

it('keeps the empty flag in the pagination links', function (): void {
    Product::factory()->count(12)->create(['price' => null]);

    $next = $this->getJson('/catalog?filter[price][empty]=true')->assertOk()->json('links.next');

    parse_str((string) parse_url($next, PHP_URL_QUERY), $query);
    expect($query)->toEqualCanonicalizing(['filter' => ['price' => ['empty' => 'true']], 'page' => '2']);
});
