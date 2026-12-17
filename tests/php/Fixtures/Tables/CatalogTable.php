<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tables;

use App\DataTable\Column;
use App\DataTable\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Tests\Fixtures\Models\Product;

/**
 * Every column type, on attributes without a model cast.
 */
final class CatalogTable extends DataTable
{
    public function query(): Builder
    {
        return Product::query();
    }

    public function columns(): array
    {
        return [
            Column::text('name')->sortable()->filterable(),
            Column::text('sku')->filterable(),
            Column::number('price')->filterable(),
            Column::number('rating')->sortable(),
            Column::boolean('featured')->sortable()->filterable(),
        ];
    }
}
