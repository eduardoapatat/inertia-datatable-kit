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
