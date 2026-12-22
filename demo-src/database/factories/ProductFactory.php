<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ProductStatus;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Every nullable column is empty now and then, so the empty filters have rows to find.
     */
    public function definition(): array
    {
        return [
            'name' => rtrim(fake()->sentence(fake()->numberBetween(1, 3)), '.'),
            'sku' => fake()->optional(0.9)->bothify('??-####'),
            'price' => fake()->optional(0.95)->randomFloat(2, 1, 2500),
            'stock' => fake()->numberBetween(0, 300),
            'featured' => fake()->optional(0.9)->boolean(20),
            'status' => fake()->optional(0.9)->randomElement(ProductStatus::cases()),
            'released_on' => fake()->boolean(85) ? fake()->dateTimeBetween('-2 years', '+3 months')->format('Y-m-d') : null,
            'published_at' => fake()->optional(0.8)->dateTimeBetween('-2 years'),
        ];
    }
}
