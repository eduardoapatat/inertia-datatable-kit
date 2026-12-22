<?php

declare(strict_types=1);

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('shows each value formatted by its column type', function () {
    $product = Product::factory()->create([
        'name' => 'Mesa de roble',
        'category_id' => Category::factory()->create(['name' => 'Muebles'])->id,
        'status' => ProductStatus::Draft,
        'price' => 1234.5,
        'released_on' => '2026-12-17',
    ]);
    $product->tags()->create(['name' => 'eco']);

    visit('/products')
        ->assertSeeIn('[data-slot=table-header]', 'Released')
        ->assertSee('Mesa de roble')
        ->assertSee('Muebles')
        ->assertSee('Draft')
        ->assertSee('$1,234.50')
        ->assertSee('Dec 17, 2026')
        ->assertSeeIn('[data-slot=badge]', 'Eco')
        ->assertSee('Showing 1–1 of 1')
        ->assertNoJavaScriptErrors();
});

it('pages through the server', function () {
    Product::factory()->count(25)->create();

    visit('/products')
        ->assertSee('Page 1 of 3')
        ->assertSee('Showing 1–10 of 25')
        ->click('[aria-label="Go to next page"]')
        ->assertSee('Page 2 of 3')
        ->assertQueryStringHas('page', '2')
        ->click('[aria-label="Go to last page"]')
        ->assertSee('Showing 21–25 of 25')
        ->assertAttribute('[aria-label="Go to next page"]', 'disabled', '')
        ->click('[aria-label="Go to first page"]')
        ->assertSee('Page 1 of 3')
        ->assertQueryStringMissing('page')
        ->assertNoJavaScriptErrors();
});

it('changes the rows per page from the first page', function () {
    Product::factory()->count(25)->create();

    visit('/products?page=3')
        ->click('[data-slot=select-trigger]')
        ->click('[role=option]:nth-child(2)')
        ->assertSee('Page 1 of 2')
        ->assertSee('Showing 1–20 of 25')
        ->assertQueryStringHas('per_page', '20')
        ->assertQueryStringMissing('page')
        ->assertNoJavaScriptErrors();
});

it('says when nothing matches', function () {
    Product::factory()->count(3)->create();

    visit('/products?filter[name]=zzz-nothing')
        ->assertSee('No results.')
        ->assertSee('No rows')
        ->assertSee('Page 1 of 1')
        ->assertNoJavaScriptErrors();
});

it('sorts from the headers, the last chosen first', function () {
    Product::factory()->create(['name' => 'Alfa', 'price' => 10]);
    Product::factory()->create(['name' => 'Beta', 'price' => 30]);
    Product::factory()->create(['name' => 'Gamma', 'price' => 20]);

    $firstName = '[data-slot=table-body] [data-slot=table-row]:first-child [data-slot=table-cell]:first-child';

    visit('/products')
        ->click('[data-slot=table-header] button[title="Price"]')
        ->click('[data-slot=dropdown-menu-checkbox-item]:has-text("Desc")')
        ->assertQueryStringHas('sort', '-price')
        ->assertSeeIn($firstName, 'Beta')
        ->click('[data-slot=table-header] button[title="Name"]')
        ->click('[data-slot=dropdown-menu-checkbox-item]:has-text("Asc")')
        ->assertQueryStringHas('sort', 'name,-price')
        ->assertSeeIn($firstName, 'Alfa')
        ->click('[data-slot=table-header] button[title="Name"]')
        ->click('[data-slot=dropdown-menu-checkbox-item]:has-text("Asc")')
        ->assertQueryStringHas('sort', '-price')
        ->assertSeeIn($firstName, 'Beta')
        ->assertNoJavaScriptErrors();
});
