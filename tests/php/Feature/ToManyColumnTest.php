<?php

declare(strict_types=1);

use App\DataTable\Column;
use App\DataTable\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Models\Category;
use Tests\Fixtures\Models\Image;
use Tests\Fixtures\Models\Manager;
use Tests\Fixtures\Models\Product;
use Tests\Fixtures\Models\Review;
use Tests\Fixtures\Models\Tag;

/**
 * Mesa has "sale" twice; "new" is inactive (activeTags() leaves it out); "old" and the blank
 * tag are not declared options; one tag has no name. Oculto is out of the table's query and
 * Caro is in through its orWhere. Muebles has two managers.
 */
function createTaggedProducts(): void
{
    $tags = [];

    foreach (['sale' => true, 'eco' => true, 'new' => false, 'old' => true, '' => true] as $name => $active) {
        $tags[$name] = Tag::query()->create(['name' => $name, 'active' => $active])->id;
    }

    $tags['unnamed'] = Tag::query()->create(['name' => null])->id;
    $muebles = Category::query()->create(['name' => 'Muebles']);
    $luz = Category::query()->create(['name' => 'Luz']);
    Manager::query()->create(['category_id' => $muebles->id, 'name' => 'Bruno']);
    Manager::query()->create(['category_id' => $muebles->id, 'name' => 'Ana']);
    Manager::query()->create(['category_id' => $luz->id, 'name' => 'Carla']);

    $products = [
        'Mesa' => [5, 60, $muebles->id, ['eco', 'sale', 'sale'], ['beto', 'ana'], ['mesa2.jpg', 'mesa1.jpg']],
        'Silla' => [5, 60, $luz->id, ['old', 'new'], [], []],
        'Lámpara' => [5, 60, null, ['unnamed'], ['carla', null], ['lampara.jpg']],
        'Cojín' => [5, 60, null, [], [], []],
        'Oculto' => [0, 60, $muebles->id, ['sale', 'eco', 'new'], ['ana'], ['oculto.jpg']],
        'Caro' => [0, 2000, $muebles->id, ['', 'sale'], [''], []],
    ];

    foreach ($products as $name => [$stock, $cost, $category, $tagNames, $authors, $paths]) {
        $product = Product::factory()->create(['name' => $name, 'stock' => $stock, 'cost' => $cost, 'category_id' => $category]);

        foreach ($tagNames as $tag) {
            DB::table('product_tag')->insert(['product_id' => $product->id, 'tag_id' => $tags[$tag]]);
        }

        foreach ($authors as $author) {
            Review::query()->create(['product_id' => $product->id, 'author' => $author]);
        }

        foreach ($paths as $path) {
            Image::query()->create(['imageable_type' => Product::class, 'imageable_id' => $product->id, 'path' => $path]);
        }
    }

    // Same id as Silla, another model: a morphMany must not take it.
    $silla = Product::query()->where('name', 'Silla')->value('id');
    Image::query()->create(['imageable_type' => Category::class, 'imageable_id' => $silla, 'path' => 'not-silla.jpg']);
}

it('sends a list of distinct values: declared options in their order, then the unknown ones', function (): void {
    createTaggedProducts();

    $rows = $this->getJson('/to-many?sort=name')->assertOk()->json('data');

    expect(array_map(fn (array $row): array => array_slice($row, 1), $rows))->toBe([
        ['name' => 'Caro', 'tags.name' => ['sale', ''], 'activeTags.name' => ['sale', ''], 'reviews.author' => [], 'images.path' => [], 'managers.name' => ['Ana', 'Bruno']],
        ['name' => 'Cojín', 'tags.name' => [], 'activeTags.name' => [], 'reviews.author' => [], 'images.path' => [], 'managers.name' => []],
        ['name' => 'Lámpara', 'tags.name' => [], 'activeTags.name' => [], 'reviews.author' => ['carla'], 'images.path' => ['lampara.jpg'], 'managers.name' => []],
        ['name' => 'Mesa', 'tags.name' => ['sale', 'eco'], 'activeTags.name' => ['sale', 'eco'], 'reviews.author' => ['ana', 'beto'], 'images.path' => ['mesa1.jpg', 'mesa2.jpg'], 'managers.name' => ['Ana', 'Bruno']],
        ['name' => 'Silla', 'tags.name' => ['new', 'old'], 'activeTags.name' => ['old'], 'reviews.author' => [], 'images.path' => [], 'managers.name' => ['Carla']],
    ]);
});

it('marks a to-many column as multiple', function (): void {
    $columns = $this->getJson('/to-many')->assertOk()->json('meta.columns');

    expect($columns[1])->toMatchArray(['id' => 'tags.name', 'type' => 'option', 'multiple' => true])
        ->and($columns[3])->toMatchArray(['id' => 'reviews.author', 'type' => 'text', 'multiple' => true])
        ->and($columns[0])->not->toHaveKey('multiple');
});

it('keeps the rows where some related value matches', function (string $query, array $expected): void {
    createTaggedProducts();

    expect(names($this->getJson("/to-many?sort=name&{$query}")))->toBe($expected);
})->with([
    'one option' => ['filter[tags.name]=sale', ['Caro', 'Mesa']],
    'any of the options' => ['filter[tags.name][]=eco&filter[tags.name][]=new', ['Mesa', 'Silla']],
    'with the constraints of the relation method' => ['filter[activeTags.name]=new', []],
    'hasMany text' => ['filter[reviews.author]=AR', ['Lámpara']],
    'morphMany, only its own model' => ['filter[images.path]=silla', []],
    'morphMany text' => ['filter[images.path]=jpg', ['Lámpara', 'Mesa']],
    'hasManyThrough, qualified' => ['filter[managers.name]=carla', ['Silla']],
    'two to-many filters' => ['filter[tags.name]=sale&filter[managers.name]=bru', ['Caro', 'Mesa']],
]);

// Empty is "no related value": no related row at all, or only rows without one.
it('counts a row without a related value as empty', function (string $query, array $expected): void {
    createTaggedProducts();

    expect(names($this->getJson("/to-many?sort=name&{$query}")))->toBe($expected);
})->with([
    'empty' => ['filter[tags.name][empty]=true', ['Cojín', 'Lámpara']],
    'not empty' => ['filter[tags.name][empty]=false', ['Caro', 'Mesa', 'Silla']],
    'blank text' => ['filter[reviews.author][empty]=true', ['Caro', 'Cojín', 'Silla']],
    'left out by the relation method' => ['filter[activeTags.name][empty]=true', ['Cojín', 'Lámpara']],
    'options or empty' => ['filter[tags.name][]=eco&filter[tags.name][empty]=true', ['Cojín', 'Lámpara', 'Mesa']],
]);

it('searches the related values', function (string $search, array $expected): void {
    createTaggedProducts();

    expect(names($this->getJson('/to-many?sort=name&search='.urlencode($search))))->toBe($expected);
})->with([
    'option label' => ['eco', ['Mesa']],
    'hasMany and hasManyThrough' => ['carla', ['Lámpara', 'Silla']],
    'every word, in different relations' => ['sale bruno', ['Caro', 'Mesa']],
    'not searchable' => ['jpg', []],
]);

it('counts each row once in each option it has', function (string $query, string $facet, array $expected): void {
    createTaggedProducts();

    expect($this->getJson("/to-many?{$query}")->assertOk()->json('meta.facets')[$facet])->toBe(counts($expected));
})->with([
    'every row' => ['', 'tags.name', [['sale', 2], ['eco', 1], ['new', 1], [null, 2]]],
    'with the constraints of the relation method' => ['', 'activeTags.name', [['sale', 2], ['eco', 1], ['new', 0], [null, 2]]],
    'own filter ignored' => ['filter[tags.name]=eco', 'tags.name', [['sale', 2], ['eco', 1], ['new', 1], [null, 2]]],
    'other filter applied' => ['filter[tags.name]=sale', 'activeTags.name', [['sale', 2], ['eco', 1], ['new', 0], [null, 0]]],
    'search applied' => ['search=carla', 'tags.name', [['sale', 0], ['eco', 0], ['new', 1], [null, 1]]],
]);

it('loads each relation once per page, whatever the number of rows', function (): void {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/to-many?filter[tags.name]=sale&search=a')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    createTaggedProducts();
    $few = $count();
    $sale = Tag::query()->where('name', 'sale')->value('id');

    foreach (range(1, 8) as $i) {
        $product = Product::factory()->create(['name' => "Extra {$i}"]);
        DB::table('product_tag')->insert(['product_id' => $product->id, 'tag_id' => $sale]);
        Review::query()->create(['product_id' => $product->id, 'author' => 'ana']);
    }

    expect($count())->toBe($few);
});

it('rejects sorting by a to-many column', function (): void {
    expect(fn () => tableOf(Product::query(), [Column::text('reviews.author')->sortable()])->toResource(request()))
        ->toThrow(LogicException::class, 'Column "reviews.author": a column of the to-many relation reviews() cannot be sorted.');
});

it('rejects a default sort by a to-many column', function (): void {
    $table = new class extends DataTable
    {
        public function query(): Builder
        {
            return Product::query();
        }

        public function columns(): array
        {
            return [Column::text('name')];
        }

        public function defaultSort(): string
        {
            return 'reviews.author';
        }
    };

    expect(fn () => $table->toResource(request()))
        ->toThrow(LogicException::class, 'Column "reviews.author": a column of the to-many relation reviews() cannot be sorted.');
});

it('rejects a column of a to-many relation that is not an option or a text', function (Column $column): void {
    expect(fn () => tableOf(Product::query(), [$column])->toResource(request()))
        ->toThrow(LogicException::class, "Column \"{$column->id}\": a {$column->type->value} column cannot read the to-many relation");
})->with([
    'number' => [fn () => Column::number('reviews.id')],
    'boolean' => [fn () => Column::boolean('activeTags.active')],
    'date' => [fn () => Column::date('tags.name')],
]);
