<?php

declare(strict_types=1);

namespace App\Tables;

use App\DataTable\Column;
use App\DataTable\DataTable;
use App\Enums\ProductStatus;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;

final class ProductsTable extends DataTable
{
    /**
     * @return Builder<Product>
     */
    public function query(): Builder
    {
        return Product::query()->withCount('tags');
    }

    public function columns(): array
    {
        return [
            Column::text('name')->sortable()->searchable()->filterable(),
            Column::text('sku')->label('SKU')->sortable()->searchable()->filterable(),
            Column::text('category.name')->label('Category')->sortable()->filterable(),
            Column::option('status', ProductStatus::class)->sortable()->filterable()->faceted(),
            Column::number('price')->sortable()->filterable()->faceted(),
            Column::number('stock')->sortable()->filterable(),
            Column::boolean('featured')->filterable()->faceted(),
            Column::option('tags.name', ['sale' => 'Sale', 'eco' => 'Eco', 'new' => 'New', 'limited' => 'Limited'])->label('Tags')->filterable()->faceted(),
            Column::number('tags_count')->label('Tag count')->computed()->sortable()->filterable(),
            Column::date('released_on')->label('Released')->sortable()->filterable()->faceted(),
            Column::dateTime('published_at')->label('Published')->sortable()->filterable(),
        ];
    }
}
