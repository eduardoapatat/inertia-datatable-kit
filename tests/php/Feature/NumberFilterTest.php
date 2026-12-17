<?php

declare(strict_types=1);

use Tests\Fixtures\Models\Product;

beforeEach(function (): void {
    Product::factory()->create(['name' => 'Lámpara', 'sku' => 'LA', 'price' => 30, 'stock' => 2]);
    Product::factory()->create(['name' => 'Silla', 'sku' => 'SI', 'price' => 45, 'stock' => 0]);
    Product::factory()->create(['name' => 'Mesa', 'sku' => 'ME', 'price' => 120, 'stock' => 5]);
    Product::factory()->create(['name' => 'Sin precio', 'sku' => 'SP', 'price' => null, 'stock' => 1]);
});

it('keeps the rows inside an inclusive range', function (string $query, array $expected, array $value): void {
    $response = $this->getJson("/products?sort=price&{$query}");

    expect(names($response))->toBe($expected);
    $response->assertJsonPath('meta.filters', [['id' => 'price', 'value' => $value]]);
})->with([
    'both bounds' => ['filter[price][gte]=30&filter[price][lte]=45', ['Lámpara', 'Silla'], [30, 45]],
    'only the lower bound' => ['filter[price][gte]=45', ['Silla', 'Mesa'], [45, null]],
    'only the upper bound' => ['filter[price][lte]=45', ['Lámpara', 'Silla'], [null, 45]],
    'an exact value' => ['filter[price]=120', ['Mesa'], [120, 120]],
    'bounds swapped' => ['filter[price][gte]=45&filter[price][lte]=30', ['Lámpara', 'Silla'], [30, 45]],
    'a decimal bound' => ['filter[price][gte]=29.5&filter[price][lte]=30.5', ['Lámpara'], [29.5, 30.5]],
    'a negative bound' => ['filter[price][gte]=-10&filter[price][lte]=30', ['Lámpara'], [-10, 30]],
    'spaces around' => ['filter[price][gte]=%2030%20', ['Lámpara', 'Silla', 'Mesa'], [30, null]],
    'one bound invalid: the other stays' => ['filter[price][gte]=30&filter[price][lte]=abc', ['Lámpara', 'Silla', 'Mesa'], [30, null]],
    'fifteen significant digits' => ['filter[price][lte]=999999999999999', ['Lámpara', 'Silla', 'Mesa'], [null, 999999999999999]],
    'trailing zeros are not significant' => ['filter[price][gte]=30.000000000000000', ['Lámpara', 'Silla', 'Mesa'], [30, null]],
]);

// Postgres types a bound by its column and fails where SQLite and MySQL convert: 1.5 or a
// number over the range of an integer column must give no rows, never an error.
it('compares any number with an integer column', function (string $query, array $expected): void {
    expect(names($this->getJson("/products?sort=price&{$query}")))->toBe($expected);
})->with([
    'a decimal on an integer column' => ['filter[price]=30.5', []],
    'a decimal bound on an integer column' => ['filter[price][gte]=30.5', ['Silla', 'Mesa']],
    'over the range of an integer column' => ['filter[price]=99999999999999', []],
    'under a number over the range' => ['filter[price][lte]=99999999999999', ['Lámpara', 'Silla', 'Mesa']],
]);

it('drops a filter whose value is not a plain decimal number', function (string $query): void {
    $this->getJson("/products?{$query}")
        ->assertOk()
        ->assertJsonCount(4, 'data')
        ->assertJsonPath('meta.filters', []);
})->with([
    'text' => ['filter[price]=abc'],
    'empty' => ['filter[price]='],
    'exponent' => ['filter[price]=1e3'],
    'infinite' => ['filter[price][gte]=1e999'],
    'INF' => ['filter[price]=INF'],
    'hexadecimal' => ['filter[price]=0x1A'],
    'decimal comma' => ['filter[price]=30,5'],
    'space inside' => ['filter[price]=3%200'],
    'plus sign' => ['filter[price]=%2B30'],
    'trailing dot' => ['filter[price]=30.'],
    'too long' => ['filter[price]=1'.str_repeat('0', 20)],
    // A double holds 15 significant digits: past them MySQL and SQLite compare a rounded number
    // while Postgres compares the exact one, and the echo could not be sent back as it is.
    'more significant digits than a double holds' => ['filter[price][gte]=29.9999999999999999'],
    'more digits than JavaScript holds' => ['filter[price][lte]=99999999999999999999'],
    'a list' => ['filter[price][]=30'],
    'unknown operators only' => ['filter[price][gt]=10&filter[price][eq]=30'],
    'a nested array as bound' => ['filter[price][gte][]=10'],
]);

it('ignores the unknown operators next to a valid bound', function (): void {
    $this->getJson('/products?filter[price][gte]=100&filter[price][gt]=1')
        ->assertOk()
        ->assertJsonPath('meta.filters', [['id' => 'price', 'value' => [100, null]]]);
});

it('combines a range with the other filters and the search', function (): void {
    expect(names($this->getJson('/products?filter[price][lte]=100&filter[name]=s')))->toBe(['Silla']);
});

it('keeps the range in the pagination links', function (): void {
    Product::factory()->count(12)->create(['price' => 50]);

    $next = $this->getJson('/products?filter[price][gte]=50')->assertOk()->json('links.next');

    parse_str((string) parse_url($next, PHP_URL_QUERY), $query);
    expect($query)->toEqualCanonicalizing(['filter' => ['price' => ['gte' => '50']], 'page' => '2']);
});

it('finds a number column by the exact value of a search word', function (string $search, array $expected): void {
    Product::factory()->create(['name' => 'Estante', 'sku' => 'ES', 'price' => 60, 'stock' => 10]);

    expect(names($this->getJson('/products?sort=name&search='.urlencode($search))))->toBe($expected);
})->with([
    'a number matches exactly, not as a part' => ['0', ['Silla']],
    'with a text word' => ['silla 0', ['Silla']],
    'a number that no row has' => ['7', []],
    'a decimal on an integer column' => ['0.5', []],
    'a word that is not a number skips the number column' => ['mesa', ['Mesa']],
]);

it('requires a word to match even when only number columns could take it', function (): void {
    // "zzz" is no number, so the only searchable column cannot hold it.
    expect(names($this->getJson('/stock?search=zzz')))->toBe([])
        ->and(names($this->getJson('/stock?search=5')))->toBe(['Mesa']);
});
