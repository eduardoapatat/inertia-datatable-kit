<?php

declare(strict_types=1);

use Tests\Fixtures\Models\Product;

it('migrates the fixture tables on the configured database', function (): void {
    Product::factory()->count(3)->create();

    expect(Product::query()->count())->toBe(3);
});
