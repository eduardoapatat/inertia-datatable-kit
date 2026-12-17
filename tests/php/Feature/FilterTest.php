<?php

declare(strict_types=1);

use App\DataTable\Column;
use Tests\Fixtures\Models\Product;

it('keeps the rows whose text column contains the value, ignoring case', function (string $value, array $expected): void {
    Product::factory()->create(['name' => 'Mesa de roble']);
    Product::factory()->create(['name' => 'Silla de roble']);
    Product::factory()->create(['name' => 'Mesa de pino']);

    expect(names($this->getJson('/products?sort=name&filter[name]='.urlencode($value))))->toBe($expected);
})->with([
    'a word' => ['mesa', ['Mesa de pino', 'Mesa de roble']],
    'upper case' => ['ROBLE', ['Mesa de roble', 'Silla de roble']],
    'the whole value, not each word' => ['mesa roble', []],
    'a phrase' => ['de roble', ['Mesa de roble', 'Silla de roble']],
]);

it('matches the user wildcards literally', function (): void {
    Product::factory()->create(['name' => 'Descuento 50%']);
    Product::factory()->create(['name' => 'Descuento 500']);

    expect(names($this->getJson('/products?filter[name]=50%25')))->toBe(['Descuento 50%']);
});

it('combines every filter and the search with AND', function (): void {
    Product::factory()->create(['name' => 'Mesa de roble', 'sku' => 'MR-01']);
    Product::factory()->create(['name' => 'Mesa de pino', 'sku' => 'MP-01']);
    Product::factory()->create(['name' => 'Silla de roble', 'sku' => 'SR-01']);

    expect(names($this->getJson('/products?filter[name]=mesa&filter[sku]=MR')))->toBe(['Mesa de roble'])
        ->and(names($this->getJson('/products?filter[name]=roble&search=silla')))->toBe(['Silla de roble']);
});

it('ignores what cannot be filtered and echoes only what was applied', function (string $query, array $expected): void {
    Product::factory()->create(['name' => 'Mesa']);

    $this->getJson("/products?{$query}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.filters', $expected);
})->with([
    'no filter' => ['', []],
    'unknown column' => ['filter[color]=rojo', []],
    'column that is not filterable' => ['filter[stock]=5', []],
    'attribute that is not a column' => ['filter[cost]=60', []],
    'empty value' => ['filter[name]=', []],
    'only spaces' => ['filter[name]=%20%20', []],
    'a list on a text column' => ['filter[name][]=mesa', []],
    'an operator not supported yet' => ['filter[name][eq]=Mesa', []],
    'filter is not an array' => ['filter=mesa', []],
    'spaces around the value' => ['filter[name]=%20mes%20', [['id' => 'name', 'value' => 'mes']]],
]);

it('echoes the filters in the order of the columns', function (): void {
    Product::factory()->create(['name' => 'Mesa', 'sku' => 'MR-01']);

    $this->getJson('/products?filter[sku]=MR&filter[name]=mesa')
        ->assertOk()
        ->assertJsonPath('meta.filters', [['id' => 'name', 'value' => 'mesa'], ['id' => 'sku', 'value' => 'MR']]);
});

it('cuts a text filter at max_filter_length characters', function (): void {
    config(['datatable.max_filter_length' => 4]);
    Product::factory()->create(['name' => 'Mesa']);

    $this->getJson('/products?filter[name]=mesas')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.filters', [['id' => 'name', 'value' => 'mesa']]);
});

it('counts and paginates only the filtered rows and keeps the filter in the links', function (): void {
    Product::factory()->count(12)->create(['name' => 'Mesa']);
    Product::factory()->count(3)->create(['name' => 'Silla']);

    $response = $this->getJson('/products?filter[name]=mesa')
        ->assertOk()
        ->assertJsonCount(10, 'data')
        ->assertJsonPath('meta.total', 12);

    parse_str((string) parse_url($response->json('links.next'), PHP_URL_QUERY), $next);
    expect($next)->toEqualCanonicalizing(['filter' => ['name' => 'mesa'], 'page' => '2']);
});

it('keeps the meaning of the conditions of the table query', function (): void {
    Product::factory()->create(['name' => 'Mesa agotada', 'stock' => 0, 'price' => 10]);
    Product::factory()->create(['name' => 'Mesa cara', 'stock' => 5, 'price' => 5000]);
    Product::factory()->create(['name' => 'Mesa normal', 'stock' => 5, 'price' => 10]);
    Product::factory()->create(['name' => 'Silla cara', 'stock' => 5, 'price' => 5000]);
    Product::factory()->create(['name' => 'Silla agotada', 'stock' => 0, 'price' => 10]);

    expect(names($this->getJson('/restock-products?filter[name]=mesa')))->toBe(['Mesa agotada', 'Mesa cara']);
});

it('reads the filters from the prefixed parameter of a named table', function (): void {
    Product::factory()->create(['name' => 'Mesa']);
    Product::factory()->create(['name' => 'Silla']);

    expect(names($this->getJson('/named-products?products_filter[name]=silla&filter[name]=mesa')))->toBe(['Silla']);
});

it('tells which columns are filterable', function (): void {
    $this->getJson('/products')
        ->assertOk()
        ->assertJsonPath('meta.columns.0.filterable', true)
        ->assertJsonPath('meta.columns.2.filterable', false);
});

it('does not filter number columns yet', function (): void {
    Column::number('price')->filterable();
})->throws(LogicException::class, 'number filters');
