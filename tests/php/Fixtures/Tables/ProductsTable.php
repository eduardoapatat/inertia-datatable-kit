<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tables;

use App\DataTable\Column;
use App\DataTable\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Tests\Fixtures\Models\Product;

final class ProductsTable extends DataTable
{
    public function query(): Builder
    {
        return Product::query();
    }

    public function columns(): array
    {
        return [
            Column::text('name')->sortable()->searchable()->filterable(),
            Column::text('sku')->sortable()->searchable()->filterable(),
            Column::number('price')->sortable()->filterable(),
            Column::number('stock')->label('Units in stock')->searchable(),
        ];
    }
}
