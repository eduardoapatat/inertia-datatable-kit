<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tables;

use App\DataTable\Column;
use App\DataTable\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Tests\Fixtures\Enums\ProductStatus;
use Tests\Fixtures\Models\Product;

/**
 * Every column type and feature at once, on a query with its own OR: what the randomized
 * oracle test compares against its in-memory model. Optionally named, to share a page.
 */
final class InventoryTable extends DataTable
{
    public function __construct(private readonly ?string $tableName = null) {}

    public function name(): ?string
    {
        return $this->tableName;
    }

    public function query(): Builder
    {
        return Product::query()->where('stock', '>', 0)->orWhere('cost', '>', 1000);
    }

    public function columns(): array
    {
        return [
            Column::text('name')->sortable()->searchable()->filterable(),
            Column::text('sku')->searchable()->filterable(),
            Column::number('price')->sortable()->searchable()->filterable(),
            Column::number('rating')->sortable()->searchable()->filterable(),
            Column::boolean('featured')->sortable()->filterable(),
            Column::option('status', ProductStatus::class)->sortable()->searchable()->filterable(),
            Column::option('priority', [1 => 'High', 2 => 'Medium', 3 => 'Low'])->sortable()->searchable()->filterable(),
            Column::date('released_on')->sortable()->filterable(),
            Column::dateTime('published_at')->sortable()->filterable(),
            Column::text('category.name')->sortable()->searchable()->filterable(),
        ];
    }
}
