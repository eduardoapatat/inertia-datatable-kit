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

    $firstName = '[data-slot=table-body] [data-slot=table-row]:first-child [data-slot=table-cell]:nth-child(2)';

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

it('searches, filters by a column and resets both', function () {
    Product::factory()->create(['name' => 'Mesa de roble', 'sku' => 'MB-0001']);
    Product::factory()->create(['name' => 'Mesa de pino', 'sku' => 'MB-0002']);
    Product::factory()->create(['name' => 'Silla', 'sku' => 'SL-0001']);

    visit('/products')
        ->type('[aria-label="Search products…"]', 'mesa')
        ->assertQueryStringHas('search', 'mesa')
        ->assertSee('Showing 1–2 of 2')
        ->assertDontSee('Silla')
        ->type('[aria-label="Filter SKU…"]', '0002')
        ->assertQueryStringHas('filter')
        ->assertSee('Showing 1–1 of 1')
        ->assertSee('Mesa de pino')
        ->click('[aria-label="Reset filters"]')
        ->assertSee('Showing 1–3 of 3')
        ->assertQueryStringMissing('search')
        ->assertQueryStringMissing('filter')
        ->assertNoJavaScriptErrors();
});

it('builds a sort from the sort menu', function () {
    Product::factory()->count(3)->create();

    $page = visit('/products')
        ->click('[aria-label="Sort"]')
        ->assertSee('No sorting applied')
        ->click('Add sort')
        ->assertQueryStringHas('sort', 'name')
        ->click('[aria-label="Direction of Name"]')
        ->click('[role=option]:has-text("Desc")')
        ->assertQueryStringHas('sort', '-name')
        ->click('Add sort')
        ->assertQueryStringHas('sort', '-name,sku')
        ->click('[data-slot=data-table-sort-item]:nth-child(2) [data-slot=data-table-sort-column]')
        ->click('[data-slot=command-item]:has-text("Price")')
        ->assertQueryStringHas('sort', '-name,price')
        ->click('[data-slot=data-table-sort-item]:first-child [aria-label="Remove sort"]')
        ->assertQueryStringHas('sort', 'price')
        ->assertSeeIn('[aria-label="Sort"]', '1')
        ->assertNoJavaScriptErrors();
});

it('filters by options and booleans from their faceted filters', function () {
    Product::factory()->create(['name' => 'Alfa', 'status' => ProductStatus::Draft, 'featured' => true]);
    Product::factory()->create(['name' => 'Beta', 'status' => ProductStatus::Draft, 'featured' => false]);
    Product::factory()->create(['name' => 'Gamma', 'status' => ProductStatus::Active, 'featured' => true]);

    visit('/products')
        ->click('[data-slot=data-table-faceted-filter]:has-text("Status")')
        ->click('[data-slot=command-item]:has-text("Draft")')
        ->assertQueryStringHas('filter')
        ->assertSee('Showing 1–2 of 2')
        ->assertDontSee('Gamma')
        ->assertSeeIn('[data-slot=data-table-faceted-filter]:has-text("Status")', 'Draft')
        ->click('[data-slot=data-table-faceted-filter]:has-text("Featured")')
        ->click('[data-slot=command-item]:has-text("Yes")')
        ->assertSee('Showing 1–1 of 1')
        ->assertSee('Alfa')
        ->click('[aria-label="Reset filters"]')
        ->assertSee('Showing 1–3 of 3')
        ->assertQueryStringMissing('filter')
        ->assertNoJavaScriptErrors();
});

it('filters by a number range', function () {
    Product::factory()->create(['name' => 'Alfa', 'price' => 50]);
    Product::factory()->create(['name' => 'Beta', 'price' => 150]);
    Product::factory()->create(['name' => 'Gamma', 'price' => 900]);

    visit('/products')
        ->click('[data-slot=data-table-range-filter]:has-text("Price")')
        ->type('[aria-label="Min"]', '100')
        ->type('[aria-label="Max"]', '500')
        ->assertSee('Showing 1–1 of 1')
        ->assertSee('Beta')
        ->assertDontSee('Gamma')
        ->assertQueryStringHas('filter')
        ->assertSeeIn('[data-slot=data-table-range-filter]:has-text("Price")', '100 – 500')
        ->click('Clear filter')
        ->assertSee('Showing 1–3 of 3')
        ->assertQueryStringMissing('filter')
        ->assertNoJavaScriptErrors();
});

it('keeps the rows without a price, alone or next to a range', function () {
    Product::factory()->create(['name' => 'Alfa', 'price' => 50]);
    Product::factory()->create(['name' => 'Beta', 'price' => 150]);
    Product::factory()->create(['name' => 'Gamma', 'price' => null]);

    visit('/products')
        ->click('[data-slot=data-table-range-filter]:has-text("Price")')
        ->assertSeeIn('[data-slot=data-table-empty-filter]', '1')
        ->click('[data-slot=data-table-empty-filter] [role=checkbox]')
        ->assertSee('Showing 1–1 of 1')
        ->assertSee('Gamma')
        ->assertDontSee('Alfa')
        ->assertSeeIn('[data-slot=data-table-range-filter]:has-text("Price")', 'No value')
        ->type('[aria-label="Min"]', '100')
        ->assertSee('Showing 1–2 of 2')
        ->assertSee('Beta')
        ->assertDontSee('Alfa')
        ->assertSeeIn('[data-slot=data-table-range-filter]:has-text("Price")', '≥ 100, No value')
        ->assertNoJavaScriptErrors();
});

it('filters by a range of days from the calendar', function () {
    Product::factory()->create(['name' => 'Alfa', 'released_on' => '2026-12-02']);
    Product::factory()->create(['name' => 'Beta', 'released_on' => '2026-12-10']);
    Product::factory()->create(['name' => 'Gamma', 'released_on' => '2026-12-20']);

    visit('/products')
        ->click('[data-slot=data-table-date-filter]:has-text("Released")')
        ->assertValue('select[aria-label="Choose the month"]', '12')
        ->assertValue('select[aria-label="Choose the year"]', '2026')
        ->click('[data-value="2026-12-05"]:not([data-outside-view])')
        ->click('[data-value="2026-12-15"]:not([data-outside-view])')
        ->assertSee('Showing 1–1 of 1')
        ->assertSee('Beta')
        ->assertDontSee('Gamma')
        ->assertSeeIn('[data-slot=data-table-date-filter]:has-text("Released")', 'Dec 5, 2026 – Dec 15, 2026')
        ->click('[aria-label="Reset filters"]')
        ->assertSee('Showing 1–3 of 3')
        ->assertQueryStringMissing('filter')
        ->assertNoJavaScriptErrors();
});

it('hides columns from the view menu and the header, and remembers them', function () {
    Product::factory()->create(['sku' => 'AB-1234']);

    $page = visit('/products')
        ->assertDontSeeIn('[data-slot=table-header]', 'Published')
        ->click('[aria-label="Toggle columns"]')
        ->click('[data-slot=command-item]:has-text("SKU")')
        ->assertDontSeeIn('[data-slot=table-header]', 'SKU')
        ->assertDontSee('AB-1234');

    $page->refresh()
        ->assertSee('Rows per page')
        ->assertDontSeeIn('[data-slot=table-header]', 'SKU')
        ->click('[aria-label="Toggle columns"]')
        ->click('[data-slot=command-item]:has-text("SKU")')
        ->assertSeeIn('[data-slot=table-header]', 'SKU')
        ->assertSee('AB-1234')
        ->click('[aria-label="Toggle columns"]')
        ->click('thead button:has-text("Price")')
        ->click('[data-slot=dropdown-menu-item]:has-text("Hide")')
        ->assertDontSeeIn('[data-slot=table-header]', 'Price')
        ->assertNoJavaScriptErrors();
});

it('edits a product and returns to the list as it was', function () {
    Product::factory()->create(['name' => 'Alfa', 'status' => ProductStatus::Active]);
    Product::factory()->create(['name' => 'Beta', 'status' => ProductStatus::Draft]);

    visit('/products?filter[status][]=active')
        ->click('[aria-label="Open actions for Alfa"]')
        ->click('[role=menuitem]:has-text("Edit")')
        ->assertPathEndsWith('/edit')
        ->assertValue('#name', 'Alfa')
        ->type('#name', 'Omega')
        ->click('Save')
        ->assertPathIs('/products')
        ->assertQueryStringHas('filter')
        ->assertSeeIn('[data-slot=table-body]', 'Omega')
        ->assertDontSeeIn('[data-slot=table-body]', 'Beta')
        ->assertNoJavaScriptErrors();
});

it('deletes a product once confirmed, keeping the filter', function () {
    Product::factory()->create(['name' => 'Alfa', 'status' => ProductStatus::Active]);
    Product::factory()->create(['name' => 'Beta', 'status' => ProductStatus::Active]);
    Product::factory()->create(['name' => 'Gamma', 'status' => ProductStatus::Draft]);

    $page = visit('/products?filter[status][]=active')
        ->click('[aria-label="Open actions for Alfa"]')
        ->click('[role=menuitem]:has-text("Delete")')
        ->assertSeeIn('[role=dialog]', 'Alfa')
        ->click('[role=dialog] button:has-text("Cancel")')
        ->assertMissing('[role=dialog]')
        ->assertSee('Showing 1–2 of 2')
        // Back to the button of its row, for whoever uses the keyboard.
        ->assertScript('document.activeElement.getAttribute("aria-label")', 'Open actions for Alfa');

    expect(Product::query()->count())->toBe(3);

    $page->click('[aria-label="Open actions for Alfa"]')
        ->click('[role=menuitem]:has-text("Delete")')
        ->click('[role=dialog] button:has-text("Delete")')
        ->assertSee('Showing 1–1 of 1')
        ->assertMissing('[role=dialog]')
        ->assertDontSeeIn('[data-slot=table-body]', 'Alfa')
        ->assertQueryStringHas('filter')
        // The page still takes clicks after a menu that opened a dialog.
        ->click('[aria-label="Open actions for Beta"]')
        ->assertVisible('[role=menuitem]:has-text("Delete")')
        ->assertNoJavaScriptErrors();
});

it('shows the new last page after deleting the only row of the last one', function () {
    Product::factory()->count(11)->sequence(fn ($sequence) => ['name' => 'Item '.($sequence->index + 1)])->create();

    visit('/products?page=2')
        ->assertSee('Showing 11–11 of 11')
        ->click('[aria-label="Open actions for Item 11"]')
        ->click('[role=menuitem]:has-text("Delete")')
        ->click('[role=dialog] button:has-text("Delete")')
        ->assertSee('Showing 1–10 of 10')
        ->assertSee('Page 1 of 1')
        ->assertNoJavaScriptErrors();
});

it('deletes the selected products once confirmed, keeping the filter', function () {
    Product::factory()->create(['name' => 'Alfa', 'status' => ProductStatus::Active]);
    Product::factory()->create(['name' => 'Beta', 'status' => ProductStatus::Active]);
    Product::factory()->create(['name' => 'Delta', 'status' => ProductStatus::Active]);
    Product::factory()->create(['name' => 'Gamma', 'status' => ProductStatus::Draft]);

    $page = visit('/products?filter[status][]=active')
        ->click('[aria-label="Select Alfa"]')
        ->click('[aria-label="Select Beta"]')
        ->assertSeeIn('[role=toolbar]', '2 selected')
        ->click('[role=toolbar] button:has-text("Delete")')
        ->assertSeeIn('[role=dialog]', 'Delete 2 products?')
        ->keys('[role=dialog]', 'Escape')
        ->assertMissing('[role=dialog]')
        // Closing the dialog keeps the selection, and the focus on what opened it.
        ->assertSeeIn('[role=toolbar]', '2 selected')
        ->assertScript('document.activeElement.textContent.trim()', 'Delete');

    expect(Product::query()->count())->toBe(4);

    $page->click('[role=toolbar] button:has-text("Delete")')
        ->click('[role=dialog] button:has-text("Delete")')
        ->assertSee('Showing 1–1 of 1')
        ->assertMissing('[role=dialog]')
        ->assertMissing('[role=toolbar]')
        ->assertSeeIn('[data-slot=table-body]', 'Delta')
        ->assertQueryStringHas('filter')
        ->assertNoJavaScriptErrors();

    expect(Product::query()->pluck('name')->sort()->values()->all())->toBe(['Delta', 'Gamma']);
});

it('forgets the selection on another page', function () {
    Product::factory()->count(11)->sequence(fn ($sequence) => ['name' => 'Item '.($sequence->index + 1)])->create();

    visit('/products')
        ->click('[aria-label="Select Item 1"]')
        ->assertSeeIn('[role=toolbar]', '1 selected')
        ->click('[aria-label="Go to next page"]')
        ->assertSee('Showing 11–11 of 11')
        ->assertMissing('[role=toolbar]')
        ->click('[aria-label="Go to previous page"]')
        ->assertSee('Showing 1–10 of 11')
        ->assertMissing('[role=toolbar]')
        ->assertNoJavaScriptErrors();
});

it('shows the new last page after deleting every row of the last one', function () {
    Product::factory()->count(12)->sequence(fn ($sequence) => ['name' => 'Item '.($sequence->index + 1)])->create();

    visit('/products?page=2')
        ->click('[aria-label="Select all rows on this page"]')
        ->click('[role=toolbar] button:has-text("Delete")')
        ->click('[role=dialog] button:has-text("Delete")')
        ->assertSee('Showing 1–10 of 10')
        ->assertMissing('[role=toolbar]')
        ->assertNoJavaScriptErrors();
});

it('leaves the pagination clear of the selection bar on a small screen', function () {
    Product::factory()->count(11)->create();

    visit('/products')
        ->resize(375, 812)
        ->click('[aria-label="Select all rows on this page"]')
        ->assertSeeIn('[role=toolbar]', '10 selected')
        ->assertScript(<<<'JS'
            (async () => {
                await Promise.all(document.querySelector('[role=toolbar]').getAnimations().map((animation) => animation.finished));
                window.scrollTo(0, document.body.scrollHeight);
                const edge = (selector, side) => document.querySelector(selector).getBoundingClientRect()[side];
                return edge('[data-slot=data-table-pagination]', 'bottom') <= edge('[role=toolbar]', 'top');
            })()
            JS)
        ->assertNoJavaScriptErrors();
});

it('shows a dash for a product without a price, and not for a free one', function () {
    Product::factory()->create(['name' => 'Alfa', 'price' => null]);
    Product::factory()->create(['name' => 'Beta', 'price' => 0]);

    visit('/products')
        ->assertSeeIn('[data-slot=table-row]:has-text("Alfa")', '—')
        ->assertSeeIn('[data-slot=table-row]:has-text("Beta")', '$0.00')
        ->assertDontSeeIn('[data-slot=table-row]:has-text("Beta")', '—')
        ->assertNoJavaScriptErrors();
});
