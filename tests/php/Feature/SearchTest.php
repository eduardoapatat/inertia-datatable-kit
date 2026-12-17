<?php

declare(strict_types=1);

use App\DataTable\Column;
use Tests\Fixtures\Models\Product;

it('requires every word to appear in some searchable column', function (string $search, array $expected): void {
    Product::factory()->create(['name' => 'Mesa de roble', 'sku' => 'MR-01']);
    Product::factory()->create(['name' => 'Mesa de pino', 'sku' => 'MP-01']);
    Product::factory()->create(['name' => 'Silla de roble', 'sku' => 'SR-01']);

    expect(names($this->getJson('/products?sort=name&search='.urlencode($search))))->toBe($expected);
})->with([
    'one word' => ['roble', ['Mesa de roble', 'Silla de roble']],
    'two words in the same column' => ['mesa roble', ['Mesa de roble']],
    'words in different columns' => ['mesa MP-01', ['Mesa de pino']],
    'part of a word' => ['rob', ['Mesa de roble', 'Silla de roble']],
    'no row has every word' => ['silla pino', []],
]);

it('ignores the case of the letters', function (): void {
    Product::factory()->create(['name' => 'Mesa de roble']);

    expect(names($this->getJson('/products?search=MESA%20ROBLE')))->toBe(['Mesa de roble']);
});

it('searches the user wildcards literally', function (string $search, array $expected): void {
    Product::factory()->create(['name' => 'Descuento 50%']);
    Product::factory()->create(['name' => 'Descuento 500']);
    Product::factory()->create(['name' => 'a_b']);
    Product::factory()->create(['name' => 'axb']);
    Product::factory()->create(['name' => 'ruta\\nueva']);
    Product::factory()->create(['name' => 'rutanueva']);

    expect(names($this->getJson('/products?sort=name&search='.urlencode($search))))->toBe($expected);
})->with([
    'percent' => ['50%', ['Descuento 50%']],
    'underscore' => ['a_b', ['a_b']],
    'backslash' => ['ruta\\nueva', ['ruta\\nueva']],
]);

it('counts and paginates only the rows that match', function (): void {
    Product::factory()->count(12)->create(['name' => 'Mesa']);
    Product::factory()->count(3)->create(['name' => 'Silla']);

    $response = $this->getJson('/products?search=mesa')
        ->assertOk()
        ->assertJsonCount(10, 'data')
        ->assertJsonPath('meta.total', 12);

    parse_str((string) parse_url($response->json('links.next'), PHP_URL_QUERY), $next);
    expect($next)->toEqualCanonicalizing(['search' => 'mesa', 'page' => '2']);
});

it('keeps the meaning of the conditions of the table query', function (): void {
    Product::factory()->create(['name' => 'Mesa agotada', 'stock' => 0, 'price' => 10]);
    Product::factory()->create(['name' => 'Mesa cara', 'stock' => 5, 'price' => 5000]);
    Product::factory()->create(['name' => 'Mesa normal', 'stock' => 5, 'price' => 10]);
    Product::factory()->create(['name' => 'Silla agotada', 'stock' => 0, 'price' => 10]);

    // (stock = 0 or price > 1000) and the search, never stock = 0 or (price > 1000 and the search)
    expect(names($this->getJson('/restock-products?search=silla')))->toBe(['Silla agotada'])
        ->and(names($this->getJson('/restock-products?search=mesa')))->toBe(['Mesa agotada', 'Mesa cara']);
});

it('echoes the search it applied', function (string $query, string $expected): void {
    Product::factory()->create(['name' => 'Mesa']);

    $this->getJson("/products?{$query}")
        ->assertOk()
        ->assertJsonPath('meta.search', $expected);
})->with([
    'no search' => ['', ''],
    'spaces around' => ['search=%20%20mesa%20%20', 'mesa'],
    'only spaces' => ['search=%20%20%20', ''],
    'array instead of text' => ['search[]=mesa', ''],
]);

it('cuts the search at max_search_length characters', function (): void {
    config(['datatable.max_search_length' => 5]);
    Product::factory()->create(['name' => 'Mesa']);

    $this->getJson('/products?search=mesas%20sillas')
        ->assertOk()
        ->assertJsonPath('meta.search', 'mesas')
        ->assertJsonCount(0, 'data');
});

it('uses at most max_search_words words', function (): void {
    config(['datatable.max_search_words' => 2]);
    Product::factory()->create(['name' => 'Mesa de roble']);

    // The third word matches nothing: it is left out, so the row is found.
    expect(names($this->getJson('/products?search=mesa%20roble%20zzz')))->toBe(['Mesa de roble']);
});

it('counts a repeated word once against max_search_words', function (): void {
    config(['datatable.max_search_words' => 2]);
    Product::factory()->create(['name' => 'Mesa de roble']);
    Product::factory()->create(['name' => 'Mesa de pino']);

    expect(names($this->getJson('/products?search=mesa%20MESA%20roble')))->toBe(['Mesa de roble']);
});

it('ignores the search on a table without searchable columns', function (): void {
    Product::factory()->count(2)->create();

    $this->getJson('/default-sorted-products?search=zzz')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.search', '');
});

it('reads the search from the prefixed parameter of a named table', function (): void {
    Product::factory()->create(['name' => 'Mesa']);
    Product::factory()->create(['name' => 'Silla']);

    expect(names($this->getJson('/named-products?products_search=silla&search=mesa')))->toBe(['Silla']);
});

it('tells which columns are searchable', function (): void {
    $this->getJson('/products')
        ->assertOk()
        ->assertJsonPath('meta.columns.0.searchable', true)
        ->assertJsonPath('meta.columns.2.searchable', false);
});

it('does not search number columns yet', function (): void {
    Column::number('price')->searchable();
})->throws(LogicException::class, 'number filters');
