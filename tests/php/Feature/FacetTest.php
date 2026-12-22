<?php

declare(strict_types=1);

use App\DataTable\Column;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Models\Category;
use Tests\Fixtures\Models\Product;
use Tests\Fixtures\Models\ProductDetail;

/**
 * Oculto is out of the table's query (no stock, low cost) and Caro is in through its orWhere;
 * Raro has a priority no option declares; Luz is inactive, so activeCategory() leaves it out.
 * Mesa's day is written as the "date" cast writes it, which SQLite keeps whole.
 */
function createFacetProducts(): void
{
    $muebles = Category::query()->create(['name' => 'Muebles']);
    $luz = Category::query()->create(['name' => 'Luz', 'active' => false]);

    $rows = [
        ['Mesa', 5, 60, 'active', 1, true, 100, 4.5, '2026-01-31 00:00:00', '2026-12-17 02:00:00', $muebles->id, 30],
        ['Silla', 5, 60, 'active', 2, false, 30, 3.0, '2026-12-17', '2026-12-17 23:30:00', $muebles->id, 5],
        ['Lámpara', 5, 60, 'draft', null, null, 5, null, null, null, $luz->id, null],
        ['Cojín', 5, 60, null, 1, false, null, 1.5, '2026-02-01', '2026-12-16 12:00:00', null, false],
        ['Oculto', 0, 60, 'archived', 3, true, 9999, 0.5, '2020-01-01', '2020-01-01 00:00:00', $muebles->id, 999],
        ['Caro', 0, 2000, 'archived', 3, true, 2000, 9.9, '2027-01-01', '2027-01-01 08:00:00', null, false],
        ['Raro', 5, 60, null, 7, null, null, null, null, null, null, false],
    ];

    foreach ($rows as [$name, $stock, $cost, $status, $priority, $featured, $price, $rating, $releasedOn, $publishedAt, $category, $weight]) {
        $product = Product::factory()->create([
            'name' => $name, 'stock' => $stock, 'cost' => $cost, 'status' => $status, 'priority' => $priority,
            'featured' => $featured, 'price' => $price, 'rating' => $rating, 'released_on' => $releasedOn,
            'published_at' => $publishedAt, 'category_id' => $category,
        ]);

        // false: no detail at all; null: a detail without a weight.
        if ($weight !== false) {
            ProductDetail::query()->create(['product_id' => $product->id, 'weight' => $weight]);
        }
    }
}

/**
 * @param  list<array{0: mixed, 1: int}>  $counts
 * @return list<array{value: mixed, count: int}>
 */
function counts(array $counts): array
{
    return array_map(fn (array $count): array => ['value' => $count[0], 'count' => $count[1]], $counts);
}

/**
 * Every facet of FacetsTable over createFacetProducts(), without filters or search.
 *
 * @return array<string, mixed>
 */
function allFacets(): array
{
    return [
        'status' => counts([['draft', 1], ['active', 2], ['archived', 1], [null, 2]]),
        'priority' => counts([[1, 2], [2, 1], [3, 1], [null, 1]]),
        'featured' => counts([[true, 2], [false, 2], [null, 2]]),
        'price' => ['min' => 5, 'max' => 2000, 'empty' => 2],
        'rating' => ['min' => 1.5, 'max' => 9.9, 'empty' => 2],
        'released_on' => ['min' => '2026-01-31', 'max' => '2027-01-01', 'empty' => 2],
        'published_at' => ['min' => '2026-12-16', 'max' => '2027-01-01', 'empty' => 2],
        'activeCategory.name' => counts([['Muebles', 2], ['Luz', 0], [null, 4]]),
        // Lámpara's detail has no weight; Cojín, Caro and Raro have no detail.
        'detail.weight' => ['min' => 5, 'max' => 30, 'empty' => 4],
    ];
}

it('sends the facets of the faceted columns over the rows of the table', function (): void {
    createFacetProducts();

    expect($this->getJson('/facets')->assertOk()->json('meta.facets'))->toBe(allFacets());
});

it('sends an empty object when no column is faceted', function (): void {
    expect($this->getJson('/products')->assertOk()->getContent())->toContain('"facets":{}');
});

// The faceted row model: a facet counts the rows of every other filter and the search, so
// after picking "Active" the other options still show how many rows they would add.
it('counts with every filter but the column own one', function (string $query, string $facet, mixed $expected): void {
    createFacetProducts();

    expect($this->getJson("/facets?{$query}")->assertOk()->json('meta.facets')[$facet])->toBe($expected);
})->with([
    'own options' => ['filter[status]=active', 'status', allFacets()['status']],
    'own empty' => ['filter[status][empty]=true', 'status', allFacets()['status']],
    'own range' => ['filter[price][gte]=50', 'price', allFacets()['price']],
    'own relation range' => ['filter[detail.weight][gte]=10', 'detail.weight', allFacets()['detail.weight']],
    'own relation options' => ['filter[activeCategory.name]=Muebles', 'activeCategory.name', allFacets()['activeCategory.name']],
    'other options' => ['filter[status]=active', 'priority', counts([[1, 1], [2, 1], [3, 0], [null, 0]])],
    'other options, range' => ['filter[status]=active', 'price', ['min' => 30, 'max' => 100, 'empty' => 0]],
    'other empty' => ['filter[status][empty]=true', 'featured', counts([[true, 0], [false, 1], [null, 1]])],
    'other range' => ['filter[price][gte]=50', 'featured', counts([[true, 2], [false, 0], [null, 0]])],
    'other relation range' => ['filter[detail.weight][gte]=10', 'status', counts([['draft', 0], ['active', 1], ['archived', 0], [null, 0]])],
    'other relation options' => ['filter[activeCategory.name]=Muebles', 'price', ['min' => 30, 'max' => 100, 'empty' => 0]],
    'search' => ['search=mesa', 'status', counts([['draft', 0], ['active', 1], ['archived', 0], [null, 0]])],
    'search, range' => ['search=mesa', 'price', ['min' => 100, 'max' => 100, 'empty' => 0]],
    'search, day' => ['search=mesa', 'released_on', ['min' => '2026-01-31', 'max' => '2026-01-31', 'empty' => 0]],
    'no rows' => ['search=zzz', 'featured', counts([[true, 0], [false, 0], [null, 0]])],
    'no rows, range' => ['search=zzz', 'published_at', ['min' => null, 'max' => null, 'empty' => 0]],
    'own range empty' => ['filter[price][empty]=true', 'price', allFacets()['price']],
    'other empty, only empty rows' => ['filter[status][empty]=true', 'price', ['min' => null, 'max' => null, 'empty' => 2]],
    'other empty, a day' => ['filter[price][empty]=true', 'released_on', ['min' => '2026-02-01', 'max' => '2026-02-01', 'empty' => 1]],
]);

it('reads the facets of a named table from its own parameters', function (): void {
    createFacetProducts();

    $named = $this->getJson('/named-facets?fac_filter[status]=active&fac_search=a&filter[status]=draft&search=zzz')->assertOk()->json('meta.facets');

    expect($named)->toBe($this->getJson('/facets?filter[status]=active&search=a')->assertOk()->json('meta.facets'));
});

it('gives the days of a datetime facet in the table time zone', function (string $route, array $expected): void {
    Product::factory()->create(['name' => 'Temprano', 'published_at' => '2026-12-17 02:00:00']);
    Product::factory()->create(['name' => 'Tarde', 'published_at' => '2026-12-17 20:00:00']);

    expect($this->getJson($route)->assertOk()->json('meta.facets.published_at'))->toBe($expected);
})->with([
    'UTC' => ['/facets', ['min' => '2026-12-17', 'max' => '2026-12-17', 'empty' => 0]],
    'Santiago, UTC-3' => ['/facets-santiago', ['min' => '2026-12-16', 'max' => '2026-12-17', 'empty' => 0]],
    'Tokyo, UTC+9' => ['/facets-tokyo', ['min' => '2026-12-17', 'max' => '2026-12-18', 'empty' => 0]],
]);

it('gives the bounds of a single negative number', function (): void {
    Product::factory()->create(['name' => 'Negativo', 'rating' => -2.5]);

    expect($this->getJson('/facets')->assertOk()->json('meta.facets.rating'))->toBe(['min' => -2.5, 'max' => -2.5, 'empty' => 0]);
});

// SQLite keeps a number over the double range as Infinity, which JSON cannot hold.
it('sends a number that is not finite as null, in the facets and in the data', function (): void {
    Product::factory()->create(['name' => 'Normal', 'rating' => 2.5]);
    Product::factory()->create(['name' => 'Infinito', 'rating' => DB::raw('9e999')]);

    $json = $this->getJson('/facets')->assertOk()->json();

    expect($json['meta']['facets']['rating'])->toBe(['min' => 2.5, 'max' => null, 'empty' => 0])
        ->and(array_column($json['data'], 'rating', 'name'))->toBe(['Normal' => 2.5, 'Infinito' => null]);
})->skip(fn (): bool => DB::connection()->getDriverName() !== 'sqlite', 'Only SQLite stores an overflowing number');

it('takes one query per faceted column, whatever the number of rows', function (): void {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/facets?filter[status]=active&search=a')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    createFacetProducts();
    $few = $count();
    Product::factory()->count(12)->create(['status' => 'active', 'name' => 'a']);

    // The count and the page, one per relation (activeCategory, detail), one per facet (9).
    expect($few)->toBe(13)->and($count())->toBe(13);
});

it('rejects a faceted text column', function (): void {
    expect(fn () => Column::text('name')->faceted())
        ->toThrow(LogicException::class, 'Column "name": a text column cannot be faceted; use an option column for a list of values.');
});

it('rejects a faceted column that is not filterable', function (): void {
    expect(fn () => tableOf(Product::query(), [Column::number('price')->faceted()])->toResource(request()))
        ->toThrow(LogicException::class, 'Column "price": a faceted column must be filterable.');
});
