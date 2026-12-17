<?php

declare(strict_types=1);

use App\DataTable\Column;
use Tests\Fixtures\Enums\ProductStatus;
use Tests\Fixtures\Models\Product;

beforeEach(function (): void {
    app('translator')->addJsonPath(__DIR__.'/../Fixtures/lang');
    app()->setLocale('es');

    Product::factory()->create(['name' => 'Lámpara', 'status' => ProductStatus::Active, 'priority' => 2, 'shelf' => '10']);
    Product::factory()->create(['name' => 'Mesa', 'status' => ProductStatus::Draft, 'priority' => 1, 'shelf' => '20']);
    Product::factory()->create(['name' => 'Silla', 'status' => ProductStatus::Archived, 'priority' => 3, 'shelf' => '99']);
    Product::factory()->create(['name' => 'Teclado', 'status' => null, 'priority' => null, 'shelf' => null]);
});

it('describes the options of each column in their declared order, with translated labels', function (): void {
    $columns = $this->getJson('/options')->assertOk()->json('meta.columns');

    expect($columns[1]['options'])->toBe([
        ['value' => 'draft', 'label' => 'Borrador'],
        ['value' => 'active', 'label' => 'Activo'],
        ['value' => 'archived', 'label' => 'Archivado'],
    ])
        ->and($columns[1]['type'])->toBe('option')
        ->and($columns[2]['options'])->toBe([
            ['value' => 1, 'label' => 'Alta'],
            ['value' => 2, 'label' => 'Media'],
            ['value' => 3, 'label' => 'Baja'],
        ])
        ->and($columns[3]['options'])->toBe([
            ['value' => 10, 'label' => 'Shelf 10'],
            ['value' => 20, 'label' => 'Shelf 20'],
        ])
        ->and($columns[0])->not->toHaveKey('options');
});

it('sends the stored value with the type of its option, and an unknown one as it is', function (): void {
    $rows = $this->getJson('/options?sort=status')->assertOk()->json('data');

    expect(array_map(fn (array $row): array => [$row['name'], $row['status'], $row['priority'], $row['shelf']], $rows))->toBe([
        ['Lámpara', 'active', 2, 10],
        ['Silla', 'archived', 3, '99'],
        ['Mesa', 'draft', 1, 20],
        ['Teclado', null, null, null],
    ]);
});

it('keeps the rows with any of the requested options', function (string $query, array $expected, array $echo): void {
    $response = $this->getJson("/options?{$query}");

    expect(names($response))->toEqualCanonicalizing($expected);
    $response->assertJsonPath('meta.filters', [$echo]);
})->with([
    'one value' => ['filter[status]=draft', ['Mesa'], ['id' => 'status', 'value' => ['draft']]],
    'a list, echoed in the order of the options' => ['filter[status][]=archived&filter[status][]=draft', ['Mesa', 'Silla'], ['id' => 'status', 'value' => ['draft', 'archived']]],
    'repeated values count once' => ['filter[status][]=draft&filter[status][]=draft', ['Mesa'], ['id' => 'status', 'value' => ['draft']]],
    'unknown values are dropped' => ['filter[status][]=draft&filter[status][]=deleted', ['Mesa'], ['id' => 'status', 'value' => ['draft']]],
    'an integer column' => ['filter[priority][]=1&filter[priority][]=3', ['Mesa', 'Silla'], ['id' => 'priority', 'value' => [1, 3]]],
    // PHP turns the keys '10' and '20' into integers: they must still match a text column.
    'a text column with numeric values' => ['filter[shelf]=20', ['Mesa'], ['id' => 'shelf', 'value' => [20]]],
    'with the rows without a value' => ['filter[status][]=draft&filter[status][empty]=true', ['Mesa', 'Teclado'], ['id' => 'status', 'value' => ['draft'], 'empty' => true]],
    'only the rows without a value' => ['filter[priority][empty]=true', ['Teclado'], ['id' => 'priority', 'value' => null, 'empty' => true]],
]);

it('drops an option filter with no known value', function (string $query): void {
    $this->getJson("/options?{$query}")
        ->assertOk()
        ->assertJsonCount(4, 'data')
        ->assertJsonPath('meta.filters', []);
})->with([
    'unknown' => ['filter[status]=deleted'],
    'the label instead of the value' => ['filter[status]=Borrador'],
    'empty' => ['filter[status]='],
    'a decimal on an integer column' => ['filter[priority]=1.5'],
    'a number over the range of the column' => ['filter[priority]=99999999999999'],
    'a nested array' => ['filter[status][][]=draft'],
    'an operator' => ['filter[status][gte]=draft'],
]);

it('finds the rows whose option label contains a search word', function (string $search, array $expected): void {
    expect(names($this->getJson("/options?search={$search}")))->toEqualCanonicalizing($expected);
})->with([
    'part of a label, any case' => ['BORR', ['Mesa']],
    'a word of the label' => ['activo', ['Lámpara']],
    'the stored value is not what the user sees' => ['draft', []],
    'next to a text column' => ['mesa%20borrador', ['Mesa']],
    'a word in several labels and a name' => ['ado', ['Mesa', 'Silla', 'Teclado']],
]);

it('sorts by the stored value with the rows without a value last', function (string $sort, array $expected): void {
    expect(names($this->getJson("/options?sort={$sort}")))->toBe($expected);
})->with([
    'ascending' => ['status', ['Lámpara', 'Silla', 'Mesa', 'Teclado']],
    'descending' => ['-status', ['Mesa', 'Silla', 'Lámpara', 'Teclado']],
    'an integer column' => ['-priority', ['Silla', 'Lámpara', 'Mesa', 'Teclado']],
]);

it('takes the labels of an enum from a closure', function (): void {
    $column = Column::option('status', ProductStatus::class, label: fn (ProductStatus $status): string => $status->label());

    expect($column->toArray()['options'] ?? null)->toBe([
        ['value' => 'draft', 'label' => 'In progress'],
        ['value' => 'active', 'label' => 'On sale'],
        ['value' => 'archived', 'label' => 'Withdrawn'],
    ]);
});

it('rejects options it cannot use', function (Closure $define, string $message): void {
    expect($define)->toThrow(LogicException::class, $message);
})->with([
    'a class that is no enum' => [fn () => Column::option('status', Product::class), 'Column "status": options must be a backed enum or a list of value => label'],
    'no options' => [fn () => Column::option('status', []), 'Column "status": options must be a backed enum or a list of value => label'],
    'a label closure without an enum' => [fn () => Column::option('status', ['a' => 'A'], label: fn (): string => 'x'), 'Column "status": a label closure only applies to an enum'],
]);
