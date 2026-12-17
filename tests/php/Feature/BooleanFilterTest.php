<?php

declare(strict_types=1);

use App\DataTable\Column;
use Tests\Fixtures\Models\Product;

beforeEach(function (): void {
    Product::factory()->create(['name' => 'Lámpara', 'featured' => true]);
    Product::factory()->create(['name' => 'Mesa', 'featured' => false]);
    Product::factory()->create(['name' => 'Silla', 'featured' => null]);
});

it('keeps the rows with the requested boolean value', function (string $value, array $expected, bool $echo): void {
    $response = $this->getJson("/catalog?sort=name&filter[featured]={$value}");

    expect(names($response))->toBe($expected);
    $response->assertJsonPath('meta.filters', [['id' => 'featured', 'value' => $echo]]);
})->with([
    'true' => ['true', ['Lámpara'], true],
    'false' => ['false', ['Mesa'], false],
    'one, like a checkbox' => ['1', ['Lámpara'], true],
    'zero, like a checkbox' => ['0', ['Mesa'], false],
    'spaces around' => ['%20true%20', ['Lámpara'], true],
]);

it('drops a boolean filter that is not true or false', function (string $value): void {
    $this->getJson("/catalog?filter[featured]={$value}")
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('meta.filters', []);
})->with(['yes', 'TRUE', '2', '', 'null']);

it('drops a list of booleans', function (): void {
    $this->getJson('/catalog?filter[featured][]=true')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('meta.filters', []);
});

it('sorts false before true and the rows without a value last', function (string $sort, array $expected): void {
    expect(names($this->getJson("/catalog?sort={$sort}")))->toBe($expected);
})->with([
    'ascending' => ['featured', ['Mesa', 'Lámpara', 'Silla']],
    'descending' => ['-featured', ['Lámpara', 'Mesa', 'Silla']],
]);

it('cannot be searched', function (): void {
    Column::boolean('featured')->searchable();
})->throws(LogicException::class, 'Column "featured": a boolean column cannot be searched');
