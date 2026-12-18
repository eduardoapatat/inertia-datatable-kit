<?php

declare(strict_types=1);

namespace Tests\Fixtures\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Tests\Fixtures\Models\Product;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->words(2, true),
            'category_id' => null,
            'sku' => $this->faker->unique()->bothify('SKU-####'),
            'price' => 100,
            'stock' => 5,
            'featured' => false,
            'rating' => null,
            'status' => null,
            'priority' => null,
            'shelf' => null,
            'released_on' => null,
            'published_at' => null,
            'cost' => 60,
        ];
    }
}
