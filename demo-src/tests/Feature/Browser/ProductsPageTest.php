<?php

declare(strict_types=1);

use App\Models\Product;
use App\Models\User;

it('shows the products page', function () {
    Product::factory()->create(['name' => 'Mesa de roble']);
    $this->actingAs(User::factory()->create());

    visit('/products')
        ->assertSee('Mesa de roble')
        ->assertNoJavaScriptErrors();
});
