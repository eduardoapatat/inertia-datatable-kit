<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        // The same catalog on every seed.
        fake()->seed(2026);

        $categories = Category::factory(8)->create();
        $tags = collect(['sale', 'eco', 'new', 'limited'])->map(fn (string $name) => Tag::create(['name' => $name]));

        Product::factory(500)
            ->sequence(fn () => ['category_id' => fake()->optional(0.9)->randomElement($categories)?->id])
            ->create()
            ->each(fn (Product $product) => $product->tags()->attach($tags->random(fake()->numberBetween(0, 3))));
    }
}
