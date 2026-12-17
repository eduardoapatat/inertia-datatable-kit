<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tables;

use App\DataTable\Column;
use App\DataTable\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Tests\Fixtures\Models\Product;

/**
 * A query with an OR: the table's own conditions must keep their meaning next to the search.
 */
final class RestockProductsTable extends DataTable
{
    public function query(): Builder
    {
        return Product::query()->where('stock', 0)->orWhere('price', '>', 1000);
    }

    public function columns(): array
    {
        return [
            Column::text('name')->searchable()->filterable(),
        ];
    }
}
