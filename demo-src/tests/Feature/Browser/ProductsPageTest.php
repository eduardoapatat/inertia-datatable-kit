<?php

declare(strict_types=1);

use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('shows the products page', function () {
    Product::factory()->create(['name' => 'Mesa de roble']);

    visit('/products')
        ->assertSee('Mesa de roble')
        ->assertNoJavaScriptErrors();
});

it('pages through the server', function () {
    Product::factory()->count(25)->create();

    visit('/products')
        ->assertSee('Page 1 of 3')
        ->click('Next page')
        ->assertSee('Page 2 of 3')
        ->assertQueryStringHas('page', '2')
        ->assertNoJavaScriptErrors();
});

it('filters and sorts from the first page', function () {
    Product::factory()->count(25)->create(['status' => ProductStatus::Active]);
    Product::factory()->create(['name' => 'Borrador barato', 'status' => ProductStatus::Draft, 'price' => 1]);
    Product::factory()->create(['name' => 'Borrador caro', 'status' => ProductStatus::Draft, 'price' => 999]);

    $page = visit('/products?page=2')
        ->click('Only drafts')
        ->assertSee('Page 1 of 1 · 2 products')
        ->click('Most expensive')
        ->assertSeeIn('ul li:first-child', 'Borrador caro');

    parse_str((string) parse_url(urldecode($page->url()), PHP_URL_QUERY), $query);

    // The server answers with the URL Symfony normalizes (sorted keys, filter[status][0]): the
    // same state.
    expect($query)->toBe(['filter' => ['status' => ['draft']], 'sort' => '-price']);
});
