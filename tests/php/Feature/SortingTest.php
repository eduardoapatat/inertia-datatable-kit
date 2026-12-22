<?php

declare(strict_types=1);

use Tests\Fixtures\Models\Product;

it('sorts by a sortable column in both directions', function (string $sort, array $expected): void {
    Product::factory()->create(['name' => 'Silla']);
    Product::factory()->create(['name' => 'Lámpara']);
    Product::factory()->create(['name' => 'Mesa']);

    expect(names($this->getJson("/products?sort={$sort}")))->toBe($expected);
})->with([
    'ascending' => ['name', ['Lámpara', 'Mesa', 'Silla']],
    'descending' => ['-name', ['Silla', 'Mesa', 'Lámpara']],
]);

it('sorts by several columns in the requested priority', function (): void {
    Product::factory()->create(['name' => 'Bandeja', 'price' => 20]);
    Product::factory()->create(['name' => 'Atril', 'price' => 50]);
    Product::factory()->create(['name' => 'Caja', 'price' => 20]);

    $response = $this->getJson('/products?sort=price,-name');

    expect(names($response))->toBe(['Caja', 'Bandeja', 'Atril']);
    $response->assertJsonPath('meta.sort', [['id' => 'price', 'desc' => false], ['id' => 'name', 'desc' => true]]);
});

it('ignores what cannot be sorted and echoes only what was applied', function (string $sort, array $expected): void {
    Product::factory()->create();

    $this->getJson("/products?{$sort}")
        ->assertOk()
        ->assertJsonPath('meta.sort', $expected);
})->with([
    'no sort' => ['', []],
    'unknown column' => ['sort=color', []],
    'column that is not sortable' => ['sort=stock', []],
    'attribute that is not a column' => ['sort=cost', []],
    'injection attempt' => ['sort=name;drop table products', []],
    'empty parts' => ['sort=,,-,name,', [['id' => 'name', 'desc' => false]]],
    'duplicate: the first one wins' => ['sort=-name,name', [['id' => 'name', 'desc' => true]]],
    'array instead of text' => ['sort[]=name', []],
    'spaces around the ids' => ['sort=%20-price%20,%20name', [['id' => 'price', 'desc' => true], ['id' => 'name', 'desc' => false]]],
]);

it('tells the frontend how many columns it may sort by', function (): void {
    Product::factory()->create();

    $this->getJson('/products')->assertOk()->assertJsonPath('meta.max_sorts', 3);

    config(['datatable.max_sorts' => 2]);

    $this->getJson('/products')->assertOk()->assertJsonPath('meta.max_sorts', 2);
});

it('applies at most max_sorts columns', function (): void {
    config(['datatable.max_sorts' => 2]);
    Product::factory()->create();

    $this->getJson('/products?sort=name,sku,price')
        ->assertOk()
        ->assertJsonPath('meta.sort', [['id' => 'name', 'desc' => false], ['id' => 'sku', 'desc' => false]]);
});

it('puts the rows without a value last in both directions', function (string $sort, array $expected): void {
    Product::factory()->create(['name' => 'Mesa', 'price' => null]);
    Product::factory()->create(['name' => 'Lámpara', 'price' => 30]);
    Product::factory()->create(['name' => 'Teclado', 'price' => null]);
    Product::factory()->create(['name' => 'Silla', 'price' => 45]);

    expect(names($this->getJson("/products?sort={$sort}")))->toBe($expected);
})->with([
    'number ascending' => ['price,name', ['Lámpara', 'Silla', 'Mesa', 'Teclado']],
    'number descending' => ['-price,name', ['Silla', 'Lámpara', 'Mesa', 'Teclado']],
]);

it('puts the rows without a text value last in both directions', function (string $sort, array $expected): void {
    Product::factory()->create(['name' => 'Mesa', 'sku' => null]);
    Product::factory()->create(['name' => 'Lámpara', 'sku' => 'B-1']);
    Product::factory()->create(['name' => 'Silla', 'sku' => 'A-1']);

    expect(names($this->getJson("/products?sort={$sort}")))->toBe($expected);
})->with([
    'ascending' => ['sku', ['Silla', 'Lámpara', 'Mesa']],
    'descending' => ['-sku', ['Lámpara', 'Silla', 'Mesa']],
]);

it('breaks ties with the primary key in the direction of the first sort column', function (string $sort, array $expected): void {
    $first = Product::factory()->create(['price' => 20]);
    $second = Product::factory()->create(['price' => 20]);
    $third = Product::factory()->create(['price' => 20]);

    $ids = array_column($this->getJson("/products?sort={$sort}")->assertOk()->json('data'), 'id');

    expect($ids)->toBe(array_map(fn (int $index): int => [$first->id, $second->id, $third->id][$index], $expected));
})->with([
    'ascending' => ['price', [0, 1, 2]],
    'descending' => ['-price', [2, 1, 0]],
]);

it('shows each row once across the pages when every row has the same date', function (string $sort, bool $descending, ?string $date): void {
    $ids = Product::factory()->count(60)->create(['published_at' => $date])->modelKeys();

    // Rewritten out of order, so the rows are not stored by id: Postgres reads them as they lie.
    foreach (collect($ids)->shuffle(7) as $id) {
        Product::query()->whereKey($id)->update(['stock' => $id]);
    }

    $seen = [];

    foreach (range(1, 6) as $page) {
        array_push($seen, ...array_column($this->getJson("/dates?sort={$sort}&page={$page}")->assertOk()->json('data'), 'id'));
    }

    expect($seen)->toBe($descending ? array_reverse($ids) : $ids);
})->with([
    'ascending' => ['published_at', false, '2026-01-15 12:00:00'],
    'descending' => ['-published_at', true, '2026-01-15 12:00:00'],
    'without a date' => ['-published_at', true, null],
]);

it('applies the default sort without echoing it as the requested one', function (): void {
    Product::factory()->create(['name' => 'Bandeja', 'price' => 20]);
    Product::factory()->create(['name' => 'Atril', 'price' => 50]);
    Product::factory()->create(['name' => 'Agenda', 'price' => 20]);

    $response = $this->getJson('/default-sorted-products');

    expect(names($response))->toBe(['Atril', 'Agenda', 'Bandeja']);
    $response->assertJsonPath('meta.sort', []);
});

it('replaces the default sort with the requested one', function (): void {
    Product::factory()->create(['name' => 'Bandeja', 'price' => 20]);
    Product::factory()->create(['name' => 'Atril', 'price' => 50]);

    $response = $this->getJson('/default-sorted-products?sort=name');

    expect(names($response))->toBe(['Atril', 'Bandeja']);
    $response->assertJsonPath('meta.sort', [['id' => 'name', 'desc' => false]]);
});

it('tells which columns are sortable', function (): void {
    $this->getJson('/products')
        ->assertOk()
        ->assertJsonPath('meta.columns.0.sortable', true)
        ->assertJsonPath('meta.columns.3.sortable', false);
});

it('reads the sort from the prefixed parameter of a named table', function (): void {
    Product::factory()->create(['name' => 'Atril']);
    Product::factory()->create(['name' => 'Bandeja']);

    $response = $this->getJson('/named-products?products_sort=-name&sort=name');

    expect(names($response))->toBe(['Bandeja', 'Atril']);
});

it('keeps the sort in the pagination links', function (): void {
    Product::factory()->count(12)->create();

    $next = $this->getJson('/products?sort=-name')->assertOk()->json('links.next');

    parse_str((string) parse_url($next, PHP_URL_QUERY), $query);
    expect($query)->toEqualCanonicalizing(['sort' => '-name', 'page' => '2']);
});
