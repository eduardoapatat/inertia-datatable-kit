<?php

declare(strict_types=1);

use App\DataTable\Column;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Models\Category;
use Tests\Fixtures\Models\ListedProduct;
use Tests\Fixtures\Models\Product;
use Tests\Fixtures\Models\Review;
use Tests\Fixtures\Models\Tag;

/**
 * Silla's only review has no rating nor day (its sum and max are null); Lámpara has no review
 * and no priority (its score is null); Cojín's first review has no author. Oculto is out of the
 * table's query and Caro is in through its orWhere. Ids follow the order of creation.
 */
function createReviewedProducts(): void
{
    $muebles = Category::query()->create(['name' => 'Muebles']);
    $luz = Category::query()->create(['name' => 'Luz']);
    $sale = Tag::query()->create(['name' => 'sale']);
    $eco = Tag::query()->create(['name' => 'eco']);

    $products = [
        'Mesa' => [5, 60, 100, 1, $muebles->id, $sale->id, [['ana', 4.5, '2026-01-10'], ['beto', 3.0, '2026-03-01']]],
        'Silla' => [5, 60, 30, 2, null, $eco->id, [['carla', null, null]]],
        'Lámpara' => [5, 60, 5, null, $muebles->id, null, []],
        'Cojín' => [2, 60, 20, 3, $luz->id, null, [[null, 5.0, '2026-12-17'], ['dani', 1.5, '2025-12-31'], ['eva', 2.0, null]]],
        'Oculto' => [0, 60, 10, 1, null, null, [['zoe', 1.0, '2026-01-01']]],
        'Caro' => [0, 2000, 2000, null, null, null, [['fede', 2.5, '2026-06-01']]],
    ];

    foreach ($products as $name => [$stock, $cost, $price, $priority, $category, $tag, $reviews]) {
        $product = Product::factory()->create([
            'name' => $name, 'stock' => $stock, 'cost' => $cost, 'price' => $price, 'priority' => $priority, 'category_id' => $category,
        ]);

        if ($tag !== null) {
            DB::table('product_tag')->insert(['product_id' => $product->id, 'tag_id' => $tag]);
        }

        foreach ($reviews as [$author, $rating, $day]) {
            Review::query()->create(['product_id' => $product->id, 'author' => $author, 'rating' => $rating, 'created_on' => $day]);
        }
    }
}

/**
 * Whether the paginated query (its count and its page) ran over the wrapped query of the table.
 *
 * @return list<bool>
 */
function wrappedQueries(Closure $request): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $request();
    DB::disableQueryLog();
    $wrapped = [];

    foreach (DB::getQueryLog() as $entry) {
        // The count and the page read products; eager loads read other tables, facets their own.
        if (str_contains($entry['query'], 'facet')) {
            continue;
        }

        if (preg_match('/\) as ["`]products["`]/', $entry['query']) === 1) {
            $wrapped[] = true;
        } elseif (preg_match('/^select .*? from ["`]products["`]/', $entry['query']) === 1) {
            $wrapped[] = false;
        }
    }

    return $wrapped;
}

it('sends the values the query computes, typed by the column', function (): void {
    createReviewedProducts();

    $rows = $this->getJson('/computed?sort=name')->assertOk()->json('data');

    expect(array_map(fn (array $row): array => array_slice($row, 1, 6), $rows))->toBe([
        ['name' => 'Caro', 'reviews_count' => 1, 'reviews_sum_rating' => 2.5, 'reviews_max_created_on' => '2026-06-01', 'last_author' => 'fede', 'score' => null],
        ['name' => 'Cojín', 'reviews_count' => 3, 'reviews_sum_rating' => 8.5, 'reviews_max_created_on' => '2026-12-17', 'last_author' => 'eva', 'score' => 32],
        ['name' => 'Lámpara', 'reviews_count' => 0, 'reviews_sum_rating' => null, 'reviews_max_created_on' => null, 'last_author' => null, 'score' => null],
        ['name' => 'Mesa', 'reviews_count' => 2, 'reviews_sum_rating' => 7.5, 'reviews_max_created_on' => '2026-03-01', 'last_author' => 'beto', 'score' => 15],
        ['name' => 'Silla', 'reviews_count' => 1, 'reviews_sum_rating' => null, 'reviews_max_created_on' => null, 'last_author' => 'carla', 'score' => 25],
    ]);
});

it('sorts by a computed value, rows without one last in both directions', function (string $sort, array $expected): void {
    createReviewedProducts();

    expect(names($this->getJson("/computed?sort={$sort}")))->toBe($expected);
})->with([
    'count' => ['reviews_count', ['Lámpara', 'Silla', 'Caro', 'Mesa', 'Cojín']],
    'count, descending' => ['-reviews_count', ['Cojín', 'Mesa', 'Caro', 'Silla', 'Lámpara']],
    'decimal sum' => ['reviews_sum_rating', ['Caro', 'Mesa', 'Cojín', 'Silla', 'Lámpara']],
    'decimal sum, descending' => ['-reviews_sum_rating', ['Cojín', 'Mesa', 'Caro', 'Lámpara', 'Silla']],
    'latest day' => ['reviews_max_created_on', ['Mesa', 'Caro', 'Cojín', 'Silla', 'Lámpara']],
    'subquery text' => ['last_author', ['Mesa', 'Silla', 'Cojín', 'Caro', 'Lámpara']],
    'expression' => ['score', ['Mesa', 'Silla', 'Cojín', 'Lámpara', 'Caro']],
    'expression, then a real column' => ['-score,name', ['Cojín', 'Silla', 'Mesa', 'Caro', 'Lámpara']],
    'a relation, then a computed value' => ['category.name,reviews_count', ['Cojín', 'Lámpara', 'Mesa', 'Silla', 'Caro']],
]);

it('sorts by a computed value by default', function (): void {
    createReviewedProducts();

    expect(names($this->getJson('/computed-default-sort')))->toBe(['Cojín', 'Mesa', 'Caro', 'Silla', 'Lámpara']);
});

it('filters by a computed value, with the filter of the column type', function (string $query, array $expected): void {
    createReviewedProducts();

    expect(names($this->getJson("/computed?sort=name&{$query}")))->toBe($expected);
})->with([
    'count range' => ['filter[reviews_count][gte]=2', ['Cojín', 'Mesa']],
    'count of zero' => ['filter[reviews_count]=0', ['Lámpara']],
    'decimal sum' => ['filter[reviews_sum_rating][lte]=5', ['Caro']],
    'empty sum' => ['filter[reviews_sum_rating][empty]=true', ['Lámpara', 'Silla']],
    'day' => ['filter[reviews_max_created_on][gte]=2026-06-01', ['Caro', 'Cojín']],
    'subquery text' => ['filter[last_author]=E', ['Caro', 'Cojín', 'Mesa']],
    'empty subquery text' => ['filter[last_author][empty]=true', ['Lámpara']],
    'expression and a decimal' => ['filter[score][lte]=15.5', ['Mesa']],
    'expression or empty' => ['filter[score][gte]=20&filter[score][empty]=true', ['Caro', 'Cojín', 'Lámpara', 'Silla']],
    'and a to-one relation' => ['filter[reviews_count][gte]=1&filter[category.name]=mueb', ['Mesa']],
    'and a to-many relation' => ['filter[tags.name]=sale&filter[reviews_count][gte]=1', ['Mesa']],
]);

it('searches the searchable computed values', function (string $search, array $expected): void {
    createReviewedProducts();

    expect(names($this->getJson('/computed?sort=name&search='.urlencode($search))))->toBe($expected);
})->with([
    'a count' => ['3', ['Cojín']],
    'a subquery text' => ['fede', ['Caro']],
    'every word' => ['2 beto', ['Mesa']],
]);

it('gives the facets of computed values', function (string $query, array $expected): void {
    createReviewedProducts();

    $facets = $this->getJson("/computed?{$query}")->assertOk()->json('meta.facets');

    expect($facets)->toBe($expected);
})->with([
    // Lámpara has no reviews and Silla's has no rating nor day: both have no sum and no latest day.
    'every row' => ['', [
        'reviews_count' => ['min' => 0, 'max' => 3, 'empty' => 0],
        'reviews_sum_rating' => ['min' => 2.5, 'max' => 8.5, 'empty' => 2],
        'reviews_max_created_on' => ['min' => '2026-03-01', 'max' => '2026-12-17', 'empty' => 2],
    ]],
    'own filter ignored, others applied' => ['filter[reviews_count][gte]=2', [
        'reviews_count' => ['min' => 0, 'max' => 3, 'empty' => 0],
        'reviews_sum_rating' => ['min' => 7.5, 'max' => 8.5, 'empty' => 0],
        'reviews_max_created_on' => ['min' => '2026-03-01', 'max' => '2026-12-17', 'empty' => 0],
    ]],
]);

it('paginates the filtered rows of a computed value', function (): void {
    createReviewedProducts();

    $meta = $this->getJson('/computed?sort=name&per_page=10&page=9&filter[reviews_count][gte]=1')->assertOk()->json('meta');

    expect([$meta['total'], $meta['last_page'], $meta['current_page']])->toBe([4, 1, 1]);
});

it('reads a named table from its own parameters', function (): void {
    createReviewedProducts();

    expect(names($this->getJson('/named-computed?cmp_sort=name&cmp_filter[reviews_count][gte]=2&filter[reviews_count]=0')))->toBe(['Cojín', 'Mesa']);
});

// The scope of the table's query runs inside the wrapped query, once.
it('keeps the scopes of the table query', function (): void {
    createReviewedProducts();

    expect(names($this->getJson('/computed-cheap?sort=reviews_count')))->toBe(['Lámpara', 'Silla', 'Cojín']);
});

// withoutGlobalScope() or withTrashed() inside query() must hold: the wrapped query does not
// add the model's scopes again.
it('keeps a model scope the table query removed', function (): void {
    createReviewedProducts();
    $table = tableOf(
        ListedProduct::query()->withoutGlobalScope('listed')->select('products.*')->addSelect(DB::raw('priority * 10 + stock as score')),
        [Column::text('name'), Column::number('score')->computed()->sortable()],
    );

    $rows = $table->toResource(Request::create('/?sort=score'))->response()->getData(true)['data'];

    expect(array_column($rows, 'name'))->toBe(['Oculto', 'Mesa', 'Silla', 'Cojín', 'Lámpara', 'Caro']);
});

it('wraps the table query only when a computed value is filtered, searched or sorted', function (string $query, bool $wrapped): void {
    createReviewedProducts();

    $queries = wrappedQueries(fn () => $this->getJson("/computed?{$query}")->assertOk());

    expect($queries)->not->toBeEmpty()->and(array_unique($queries))->toBe([$wrapped]);
})->with([
    'real columns only' => ['sort=name&filter[category.name]=m', false],
    'a computed sort' => ['sort=-score', true],
    'a computed filter' => ['filter[last_author]=a', true],
    'a search with computed columns' => ['search=a', true],
]);

it('rejects a computed column on a relation path', function (): void {
    expect(fn () => Column::text('category.name')->computed())
        ->toThrow(LogicException::class, 'Column "category.name": a computed column is an alias of query(), not a relation path.');
});

it('rejects a computed column the query does not select', function (): void {
    Product::factory()->create();

    expect(fn () => tableOf(Product::query(), [Column::number('reviews_count')->computed()])->toResource(request()))
        ->toThrow(LogicException::class, 'Column "reviews_count": computed, but query() does not select it; add it with withCount(), withSum() or addSelect().');
});
