<?php

declare(strict_types=1);

use App\Models\Product;
use App\Models\User;

it('sends guests to the login', function (string $method, string $path) {
    $product = Product::factory()->create(['name' => 'Alfa']);

    $this->{$method}("/products/{$product->id}{$path}")->assertRedirect('/login');

    expect($product->fresh()?->name)->toBe('Alfa');
})->with([
    'edit' => ['get', '/edit'],
    'update' => ['put', ''],
    'destroy' => ['delete', ''],
]);

it('saves a product', function () {
    $product = Product::factory()->create();

    $this->actingAs(User::factory()->create())
        ->put("/products/{$product->id}", ['name' => 'Omega', 'sku' => null, 'price' => '12.50', 'stock' => 3])
        ->assertRedirect('/products');

    expect($product->fresh()?->only(['name', 'sku', 'price', 'stock']))
        ->toBe(['name' => 'Omega', 'sku' => null, 'price' => '12.50', 'stock' => 3]);
});

it('returns to the list it came from, and only to the list', function (string $from, string $to) {
    $product = Product::factory()->create();

    $this->actingAs(User::factory()->create());
    $this->get("/products/{$product->id}/edit", ['referer' => url($from)])->assertOk();

    $this->put("/products/{$product->id}", ['name' => 'Omega', 'stock' => 3])->assertRedirect($to);
})->with([
    'the filtered list' => ['/products?page=2&search=a', '/products?page=2&search=a'],
    'another page' => ['/dashboard', '/products'],
]);

it('saves nothing when a value is invalid', function (array $values, string $error) {
    $product = Product::factory()->create(['name' => 'Alfa', 'price' => 5, 'stock' => 1]);

    $this->actingAs(User::factory()->create())
        ->put("/products/{$product->id}", ['name' => 'Omega', 'price' => 10, 'stock' => 2, ...$values])
        ->assertSessionHasErrors($error);

    expect($product->fresh()?->name)->toBe('Alfa');
})->with([
    'no name' => [['name' => ''], 'name'],
    'negative price' => [['price' => -1], 'price'],
    'price that is no number' => [['price' => 'abc'], 'price'],
    'stock with decimals' => [['stock' => 1.5], 'stock'],
]);

it('deletes only that product', function () {
    [$alfa, $beta] = Product::factory()->count(2)->create();

    $this->actingAs(User::factory()->create())
        ->from('/products?page=2')
        ->delete("/products/{$alfa->id}")
        ->assertRedirect('/products?page=2');

    expect(Product::query()->pluck('id')->all())->toBe([$beta->id]);
});

it('sends guests who delete several to the login', function () {
    $product = Product::factory()->create();

    $this->delete('/products', ['ids' => [$product->id]])->assertRedirect('/login');

    expect(Product::query()->count())->toBe(1);
});

it('deletes only the products chosen, whether or not some are already gone', function () {
    [$alfa, $beta, $gamma] = Product::factory()->count(3)->create();

    $this->actingAs(User::factory()->create())
        ->from('/products?page=2')
        ->delete('/products', ['ids' => [$alfa->id, $gamma->id, 999]])
        ->assertRedirect('/products?page=2')
        ->assertInertiaFlash('toast.message', '2 products deleted.');

    expect(Product::query()->pluck('id')->all())->toBe([$beta->id]);
});

it('deletes nothing when the list of products is invalid', function (mixed $ids, string $error) {
    Product::factory()->create(['id' => 1]);

    $this->actingAs(User::factory()->create())
        ->delete('/products', ['ids' => $ids])
        ->assertSessionHasErrors($error);

    expect(Product::query()->count())->toBe(1);
})->with([
    'none' => [[], 'ids'],
    'no list' => ['1', 'ids'],
    'an id that is no number' => [[1, 'abc'], 'ids.1'],
    'more than a page holds' => [range(1, 101), 'ids'],
]);
