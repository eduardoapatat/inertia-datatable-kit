<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tables;

use App\DataTable\Column;
use App\DataTable\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Tests\Fixtures\Enums\ProductStatus;
use Tests\Fixtures\Models\Product;

/**
 * Option columns: an enum cast on the model, an integer column and a text column whose numeric
 * values PHP turns into integer keys.
 */
final class OptionsTable extends DataTable
{
    public function query(): Builder
    {
        return Product::query();
    }

    public function columns(): array
    {
        return [
            Column::text('name')->searchable(),
            Column::option('status', ProductStatus::class)->sortable()->searchable()->filterable(),
            Column::option('priority', [1 => 'High', 2 => 'Medium', 3 => 'Low'])->sortable()->filterable(),
            Column::option('shelf', ['10' => 'Shelf 10', '20' => 'Shelf 20'])->filterable(),
        ];
    }
}
