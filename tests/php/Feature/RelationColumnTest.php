<?php

declare(strict_types=1);

use App\DataTable\Column;
use App\DataTable\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Models\Category;
use Tests\Fixtures\Models\Image;
use Tests\Fixtures\Models\Manager;
use Tests\Fixtures\Models\Product;
use Tests\Fixtures\Models\ProductDetail;

/**
 * Luz is inactive (activeCategory() leaves it out), the third category has no name and no
 * manager, Silla has a detail without values and Cojín has no related row at all. Managers
 * have a name like categories: an unqualified "name" in a hasOneThrough query is ambiguous.
 */
function createRelatedProducts(): void
{
    $muebles = Category::query()->create(['name' => 'Muebles']);
    $luz = Category::query()->create(['name' => 'Luz', 'active' => false]);
    $unnamed = Category::query()->create(['name' => null]);
    Manager::query()->create(['category_id' => $muebles->id, 'name' => 'Ana']);
    Manager::query()->create(['category_id' => $luz->id, 'name' => 'Bruno']);

    $mesa = Product::factory()->create(['name' => 'Mesa', 'category_id' => $muebles->id]);
    $lampara = Product::factory()->create(['name' => 'Lámpara', 'category_id' => $luz->id]);
    $silla = Product::factory()->create(['name' => 'Silla', 'category_id' => $muebles->id]);
    Product::factory()->create(['name' => 'Cojín', 'category_id' => null]);
    $foco = Product::factory()->create(['name' => 'Foco', 'category_id' => $unnamed->id]);

    ProductDetail::query()->create(['product_id' => $mesa->id, 'weight' => 30, 'fragile' => false, 'finish' => 'matte', 'expires_on' => '2026-12-17']);
    ProductDetail::query()->create(['product_id' => $lampara->id, 'weight' => 2, 'fragile' => true, 'finish' => 'gloss', 'expires_on' => '2027-01-10']);
    ProductDetail::query()->create(['product_id' => $silla->id]);
    ProductDetail::query()->create(['product_id' => $foco->id, 'weight' => 5, 'fragile' => 1, 'finish' => 'matte']);

    Image::query()->create(['imageable_type' => Product::class, 'imageable_id' => $mesa->id, 'path' => 'mesa.jpg']);
    Image::query()->create(['imageable_type' => Product::class, 'imageable_id' => $lampara->id, 'path' => 'lampara.jpg']);
    // Same id as Silla, another model: a morphOne must not take it.
    Image::query()->create(['imageable_type' => Category::class, 'imageable_id' => $silla->id, 'path' => 'not-silla.jpg']);
}

/**
 * A table over any query, to declare the columns a test needs.
 *
 * @param  Builder<covariant Model>  $query
 * @param  list<Column>  $columns
 */
function tableOf(Builder $query, array $columns): DataTable
{
    return new class($query, $columns) extends DataTable
    {
        /**
         * @param  Builder<covariant Model>  $base
         * @param  list<Column>  $declared
         */
        public function __construct(private readonly Builder $base, private readonly array $declared) {}

        public function query(): Builder
        {
            return clone $this->base;
        }

        public function columns(): array
        {
            return $this->declared;
        }
    };
}

it('sends each relation value under the column path, typed by the column', function (): void {
    createRelatedProducts();

    $rows = $this->getJson('/relations?sort=name')->assertOk()->json('data');

    expect(array_map(fn (array $row): array => array_slice($row, 1), $rows))->toBe([
        ['name' => 'Cojín', 'category.name' => null, 'activeCategory.name' => null, 'detail.weight' => null, 'detail.fragile' => null, 'detail.finish' => null, 'detail.expires_on' => null, 'manager.name' => null, 'image.path' => null],
        ['name' => 'Foco', 'category.name' => null, 'activeCategory.name' => null, 'detail.weight' => 5, 'detail.fragile' => true, 'detail.finish' => 'matte', 'detail.expires_on' => null, 'manager.name' => null, 'image.path' => null],
        ['name' => 'Lámpara', 'category.name' => 'Luz', 'activeCategory.name' => null, 'detail.weight' => 2, 'detail.fragile' => true, 'detail.finish' => 'gloss', 'detail.expires_on' => '2027-01-10', 'manager.name' => 'Bruno', 'image.path' => 'lampara.jpg'],
        ['name' => 'Mesa', 'category.name' => 'Muebles', 'activeCategory.name' => 'Muebles', 'detail.weight' => 30, 'detail.fragile' => false, 'detail.finish' => 'matte', 'detail.expires_on' => '2026-12-17', 'manager.name' => 'Ana', 'image.path' => 'mesa.jpg'],
        ['name' => 'Silla', 'category.name' => 'Muebles', 'activeCategory.name' => 'Muebles', 'detail.weight' => null, 'detail.fragile' => null, 'detail.finish' => null, 'detail.expires_on' => null, 'manager.name' => 'Ana', 'image.path' => null],
    ]);
});

it('describes a relation column by its path, labelled from it', function (): void {
    $columns = $this->getJson('/relations')->assertOk()->json('meta.columns');

    expect($columns[1])->toMatchArray(['id' => 'category.name', 'type' => 'text', 'label' => 'Category Name'])
        ->and($columns[2])->toMatchArray(['id' => 'activeCategory.name', 'label' => 'Active category'])
        ->and($columns[3])->toMatchArray(['id' => 'detail.weight', 'type' => 'number', 'label' => 'Detail Weight']);
});

it('sorts by a relation value, rows without one last in both directions', function (string $sort, array $expected): void {
    createRelatedProducts();

    $response = $this->getJson("/relations?sort={$sort}");

    expect(names($response))->toBe($expected);
})->with([
    'belongsTo' => ['category.name', ['Lámpara', 'Mesa', 'Silla', 'Cojín', 'Foco']],
    'belongsTo, descending' => ['-category.name', ['Silla', 'Mesa', 'Lámpara', 'Foco', 'Cojín']],
    'with the constraints of the relation method' => ['activeCategory.name', ['Mesa', 'Silla', 'Lámpara', 'Cojín', 'Foco']],
    'hasOne number' => ['detail.weight', ['Lámpara', 'Foco', 'Mesa', 'Silla', 'Cojín']],
    'hasOne number, descending' => ['-detail.weight', ['Mesa', 'Foco', 'Lámpara', 'Cojín', 'Silla']],
    'hasOne boolean, descending' => ['-detail.fragile', ['Foco', 'Lámpara', 'Mesa', 'Cojín', 'Silla']],
    'hasOne date' => ['detail.expires_on', ['Mesa', 'Lámpara', 'Silla', 'Cojín', 'Foco']],
    'hasOneThrough, qualified' => ['manager.name', ['Mesa', 'Silla', 'Lámpara', 'Cojín', 'Foco']],
    'morphOne, only its own model' => ['image.path', ['Lámpara', 'Mesa', 'Silla', 'Cojín', 'Foco']],
    'then another column' => ['category.name,-name', ['Lámpara', 'Silla', 'Mesa', 'Foco', 'Cojín']],
]);

it('filters by a relation value, with the filter of the column type', function (string $query, array $expected): void {
    createRelatedProducts();

    $response = $this->getJson("/relations?sort=name&{$query}");

    expect(names($response))->toBe($expected);
})->with([
    'text' => ['filter[category.name]=mueb', ['Mesa', 'Silla']],
    'with the constraints of the relation method' => ['filter[activeCategory.name]=luz', []],
    'number range' => ['filter[detail.weight][gte]=5', ['Foco', 'Mesa']],
    'boolean true' => ['filter[detail.fragile]=true', ['Foco', 'Lámpara']],
    'boolean false' => ['filter[detail.fragile]=false', ['Mesa']],
    'option' => ['filter[detail.finish]=matte', ['Foco', 'Mesa']],
    'date range' => ['filter[detail.expires_on][lte]=2026-12-31', ['Mesa']],
    'hasOneThrough' => ['filter[manager.name]=ana', ['Mesa', 'Silla']],
    'hasOneThrough, qualified' => ['filter[manager.name]=mueb', []],
    'morphOne, only its own model' => ['filter[image.path]=silla', []],
    'two relations' => ['filter[category.name]=mueb&filter[detail.weight][gte]=10', ['Mesa']],
]);

// A row without a related row and a related row without a value are the same to a user.
it('counts a missing related row as empty', function (string $query, array $expected): void {
    createRelatedProducts();

    $response = $this->getJson("/relations?sort=name&{$query}");

    expect(names($response))->toBe($expected);
})->with([
    'empty' => ['filter[category.name][empty]=true', ['Cojín', 'Foco']],
    'not empty' => ['filter[category.name][empty]=false', ['Lámpara', 'Mesa', 'Silla']],
    'empty hasOne' => ['filter[detail.weight][empty]=true', ['Cojín', 'Silla']],
    'left out by the relation method' => ['filter[activeCategory.name][empty]=true', ['Cojín', 'Foco', 'Lámpara']],
    'range or empty' => ['filter[detail.weight][gte]=10&filter[detail.weight][empty]=true', ['Cojín', 'Mesa', 'Silla']],
    'options or empty' => ['filter[detail.finish][]=gloss&filter[detail.finish][empty]=true', ['Cojín', 'Lámpara', 'Silla']],
]);

it('counts a blank related text as empty', function (): void {
    Product::factory()->create(['name' => 'Vela', 'category_id' => Category::query()->create(['name' => ''])->id]);
    Product::factory()->create(['name' => 'Mesa', 'category_id' => Category::query()->create(['name' => 'Muebles'])->id]);

    expect(names($this->getJson('/relations?filter[category.name][empty]=true')))->toBe(['Vela'])
        ->and(names($this->getJson('/relations?filter[category.name][empty]=false')))->toBe(['Mesa']);
});

it('echoes a relation filter and sort under the column path', function (): void {
    createRelatedProducts();

    $meta = $this->getJson('/relations?sort=-category.name&filter[category.name]=mueb&filter[detail.weight][gte]=10&filter[detail.weight][empty]=true')
        ->assertOk()
        ->json('meta');

    expect($meta['sort'])->toBe([['id' => 'category.name', 'desc' => true]])
        ->and($meta['filters'])->toBe([
            ['id' => 'category.name', 'value' => 'mueb'],
            ['id' => 'detail.weight', 'value' => [10, null], 'empty' => true],
        ]);
});

it('searches the searchable relation values', function (string $search, array $expected): void {
    createRelatedProducts();

    $response = $this->getJson('/relations?sort=name&search='.urlencode($search));

    expect(names($response))->toBe($expected);
})->with([
    'belongsTo' => ['mueb', ['Mesa', 'Silla']],
    'hasOneThrough' => ['bruno', ['Lámpara']],
    'number' => ['30', ['Mesa']],
    'option label' => ['gloss', ['Lámpara']],
    'every word, in different relations' => ['mueb ana', ['Mesa', 'Silla']],
    'not searchable' => ['jpg', []],
]);

it('qualifies a self-referencing relation with the alias Eloquent gives it', function (string $query, array $expected): void {
    $hogar = Category::query()->create(['name' => 'Hogar']);
    $muebles = Category::query()->create(['name' => 'Muebles', 'parent_id' => $hogar->id]);
    Category::query()->create(['name' => 'Sillas', 'parent_id' => $muebles->id]);
    Category::query()->create(['name' => 'Luz']);

    expect(names($this->getJson("/categories?{$query}")))->toBe($expected);
})->with([
    'sort' => ['sort=parent.name', ['Muebles', 'Sillas', 'Hogar', 'Luz']],
    'filter' => ['sort=name&filter[parent.name]=hog', ['Muebles']],
    'empty' => ['sort=name&filter[parent.name][empty]=true', ['Hogar', 'Luz']],
    'search' => ['sort=name&search=mueb', ['Muebles', 'Sillas']],
]);

it('loads each relation once per page, whatever the number of rows', function (): void {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/relations?sort=category.name&filter[detail.weight][gte]=0&search=a')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    createRelatedProducts();
    $few = $count();
    $categories = Category::query()->pluck('id')->all();

    foreach (range(1, 8) as $i) {
        $product = Product::factory()->create(['name' => "Extra {$i}", 'category_id' => $categories[$i % 3]]);
        ProductDetail::query()->create(['product_id' => $product->id, 'weight' => $i]);
    }

    expect($count())->toBe($few);
});

it('rejects a path that is not "relation.attribute"', function (string $id, string $message): void {
    expect(fn () => Column::text($id))->toThrow(LogicException::class, $message);
})->with([
    'two relations' => ['category.parent.name', 'Column "category.parent.name": only one relation level is supported'],
    'no relation' => ['.name', 'Column ".name": a relation column is written "relation.attribute"'],
    'no attribute' => ['category.', 'Column "category.": a relation column is written "relation.attribute"'],
]);

it('rejects a column on what is not a supported to-one relation', function (Closure $query, string $id, string $message): void {
    expect(fn () => tableOf($query(), [Column::text($id)])->toResource(request()))
        ->toThrow(LogicException::class, $message);
})->with([
    'no such method' => [fn () => Product::query(), 'missing.name', 'Column "missing.name": '.Product::class.' has no relation missing()'],
    'not a relation' => [fn () => Product::query(), 'label.name', 'Column "label.name": '.Product::class.'::label() does not return a relation'],
    'to-many' => [fn () => Category::query(), 'products.name', 'Column "products.name": products() is a HasMany relation; use belongsTo, hasOne, hasOneThrough or morphOne'],
    'morphTo' => [fn () => Image::query(), 'imageable.name', 'Column "imageable.name": imageable() is a MorphTo relation; use belongsTo, hasOne, hasOneThrough or morphOne'],
]);
