<?php

declare(strict_types=1);

use Tests\Fixtures\Models\Product;

// Without a model cast, MySQL and SQLite give booleans as 0/1 and MySQL and Postgres give
// decimals as strings: the column type decides the JSON the frontend gets.
it('gives each value the shape of its column type, whatever the database returns', function (): void {
    Product::factory()->create(['name' => 'Lámpara', 'price' => 30, 'rating' => 4.5, 'featured' => true]);
    Product::factory()->create(['name' => 'Mesa', 'price' => null, 'rating' => 3, 'featured' => false]);
    Product::factory()->create(['name' => 'Silla', 'price' => 45, 'rating' => null, 'featured' => null]);

    $rows = $this->getJson('/catalog?sort=name')->assertOk()->json('data');

    expect(array_map(fn (array $row): array => [$row['price'], $row['rating'], $row['featured']], $rows))->toBe([
        [30, 4.5, true],
        [null, 3, false],
        [45, null, null],
    ]);
});
