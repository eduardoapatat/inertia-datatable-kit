<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tables;

use App\DataTable\Column;
use App\DataTable\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Tests\Fixtures\Models\Product;

/**
 * A table with a name, as when a page shows more than one: its parameters are prefixed.
 */
final class NamedProductsTable extends DataTable
{
    public function query(): Builder
    {
        return Product::query();
    }

    public function columns(): array
    {
        return [
            Column::text('name')->sortable()->searchable()->filterable(),
        ];
    }

    public function name(): string
    {
        return 'products';
    }

    public function perPage(): int
    {
        return 5;
    }

    public function perPageOptions(): array
    {
        return [5, 15];
    }
}
