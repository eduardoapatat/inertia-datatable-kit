<?php

declare(strict_types=1);

use App\Tables\ProductsTable;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/products', fn () => Inertia::render('Products', [
        'products' => ProductsTable::make(),
    ]))->name('products');
});
