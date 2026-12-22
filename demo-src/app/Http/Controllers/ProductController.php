<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Product;
use App\Tables\ProductsTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Products', [
            'products' => ProductsTable::make(),
        ]);
    }

    public function edit(Product $product): Response
    {
        $previous = url()->previous();

        // Saving returns to the list with the filters and page it had.
        if (strtok($previous, '?') === route('products')) {
            redirect()->setIntendedUrl($previous);
        }

        return Inertia::render('ProductEdit', [
            'product' => $product->only(['id', 'name', 'sku', 'price', 'stock']),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $product->update($request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:255'],
            'price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'stock' => ['required', 'integer', 'min:0', 'max:1000000'],
        ]));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Product updated.']);

        return redirect()->intended(route('products'));
    }

    public function destroy(Product $product): RedirectResponse
    {
        $product->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Product deleted.']);

        return back(fallback: route('products'));
    }

    public function destroyMany(Request $request): RedirectResponse
    {
        $request->validate([
            'ids' => ['required', 'array', 'max:100'],
            'ids.*' => ['integer'],
        ]);

        // One by one, so each product fires its model events. One already gone is no error.
        $products = Product::query()->findMany($request->array('ids'));
        $products->each(fn (Product $product) => $product->delete());

        $count = $products->count();
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$count} ".Str::plural('product', $count).' deleted.']);

        return back(fallback: route('products'));
    }
}
