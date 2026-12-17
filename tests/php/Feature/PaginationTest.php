<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Models\Product;
use Tests\Fixtures\Tables\ProductsTable;

it('returns the first page with the paginator meta of Laravel when no parameters are given', function (): void {
    Product::factory()->count(12)->create();

    $response = $this->getJson('/products');

    expect(array_keys($response->json()))->toBe(['data', 'links', 'meta']);

    $response
        ->assertOk()
        ->assertJsonCount(10, 'data')
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.last_page', 2)
        ->assertJsonPath('meta.per_page', 10)
        ->assertJsonPath('meta.total', 12)
        ->assertJsonPath('meta.from', 1)
        ->assertJsonPath('meta.to', 10)
        ->assertJsonPath('links.next', 'http://localhost/products?page=2')
        ->assertJsonPath('meta.per_page_options', [10, 20, 30, 50]);
});

it('returns the requested page', function (): void {
    Product::factory()->count(12)->create();

    $this->getJson('/products?page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('meta.from', 11)
        ->assertJsonPath('meta.to', 12);
});

it('clamps a page beyond the last one to the last page', function (): void {
    Product::factory()->count(12)->create();

    $this->getJson('/products?page=99')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.current_page', 2);
});

it('falls back to the first page when the page is not a positive integer', function (string $query): void {
    Product::factory()->count(12)->create();

    $this->getJson("/products?{$query}")
        ->assertOk()
        ->assertJsonCount(10, 'data')
        ->assertJsonPath('meta.current_page', 1);
})->with([
    'zero' => 'page=0',
    'negative' => 'page=-1',
    'text' => 'page=abc',
    'decimal' => 'page=1.5',
    'empty' => 'page=',
    'array' => 'page[]=2',
    'beyond PHP_INT_MAX' => 'page=99999999999999999999',
]);

it('uses the requested page size only when it is an allowed option', function (string $query, int $expected): void {
    Product::factory()->count(25)->create();

    $this->getJson("/products?{$query}")
        ->assertOk()
        ->assertJsonPath('meta.per_page', $expected);
})->with([
    'allowed option' => ['per_page=20', 20],
    'value outside the options' => ['per_page=1000', 10],
    'zero' => ['per_page=0', 10],
    'text' => ['per_page=all', 10],
    'array' => ['per_page[]=20', 10],
]);

it('returns an empty first page when there are no rows', function (): void {
    $this->getJson('/products?page=3')
        ->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('meta.current_page', 1)
        ->assertJsonPath('meta.last_page', 1)
        ->assertJsonPath('meta.total', 0)
        ->assertJsonPath('meta.from', null)
        ->assertJsonPath('meta.to', null);
});

it('orders the rows by the primary key so pages are stable', function (): void {
    Product::factory()->count(3)->create();
    DB::enableQueryLog();

    $this->getJson('/products')->assertOk();

    $select = collect(DB::getQueryLog())->pluck('query')->last(fn (string $sql): bool => str_starts_with($sql, 'select *'));

    expect($select)->toContain('order by '.DB::getQueryGrammar()->wrap('products.id').' asc');
});

it('sends only the declared columns and the row key', function (): void {
    $product = Product::factory()->create(['name' => 'Lamp', 'sku' => 'L-1', 'price' => 30, 'stock' => 2, 'cost' => 12]);

    $this->getJson('/products')
        ->assertOk()
        ->assertJsonPath('data', [['id' => $product->id, 'name' => 'Lamp', 'sku' => 'L-1', 'price' => 30, 'stock' => 2]])
        ->assertJsonPath('meta.row_key', 'id');
});

it('describes the columns with their type and a translatable label', function (): void {
    app('translator')->addJsonPath(__DIR__.'/../Fixtures/lang');
    app()->setLocale('es');

    $this->getJson('/products')
        ->assertOk()
        ->assertJsonPath('meta.columns', [
            ['id' => 'name', 'type' => 'text', 'label' => 'Nombre', 'sortable' => true, 'searchable' => true, 'filterable' => true],
            ['id' => 'sku', 'type' => 'text', 'label' => 'SKU', 'sortable' => true, 'searchable' => true, 'filterable' => true],
            ['id' => 'price', 'type' => 'number', 'label' => 'Precio', 'sortable' => true, 'searchable' => false, 'filterable' => false],
            ['id' => 'stock', 'type' => 'number', 'label' => 'Unidades en stock', 'sortable' => false, 'searchable' => false, 'filterable' => false],
        ]);
});

it('rejects a default page size that is not one of the options', function (array $config, string $message): void {
    config(['datatable' => $config]);

    $this->withoutExceptionHandling();

    expect(fn () => $this->getJson('/products'))->toThrow(LogicException::class, $message);
})->with([
    'default outside the options' => [['per_page' => 15, 'per_page_options' => [10, 20]], 'the default per page (15) must be one of the per page options [10, 20]'],
    'missing config' => [[], 'config datatable.per_page_options must be a list of integers'],
    'empty options' => [['per_page' => 10, 'per_page_options' => []], 'the per page options must be a non-empty list of positive integers'],
    'missing default' => [['per_page_options' => [10, 20]], 'config datatable.per_page must be an integer'],
    'options with a zero' => [['per_page' => 10, 'per_page_options' => [0, 10]], 'the per page options must be a non-empty list of positive integers'],
]);

it('prefixes the query parameters with the table name', function (): void {
    Product::factory()->count(20)->create();

    $response = $this->getJson('/named-products?products_page=2&products_per_page=15&page=3&per_page=5')
        ->assertOk()
        ->assertJsonCount(5, 'data')
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('meta.per_page', 15);

    // The other parameters of the page (another table's, a search…) survive in the links.
    parse_str((string) parse_url($response->json('links.prev'), PHP_URL_QUERY), $prev);
    expect($prev)->toEqualCanonicalizing(['products_page' => '1', 'products_per_page' => '15', 'page' => '3', 'per_page' => '5']);
});

it('gives the same payload as an array, which is what an Inertia prop receives', function (): void {
    Product::factory()->count(12)->create();
    Route::get('/products-as-array', fn (): array => ProductsTable::make()->toArray());

    $asResponse = $this->getJson('/products?page=2')->json();
    $asArray = $this->getJson('/products-as-array?page=2')->json();

    // Only the URLs differ: they point to the route that served each one.
    expect(json_decode(str_replace('/products-as-array', '/products', (string) json_encode($asArray)), true))->toBe($asResponse);
});
