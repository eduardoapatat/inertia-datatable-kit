<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tables;

use App\DataTable\Column;
use App\DataTable\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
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
        return Product::query()
            ->withCount('tags')
            ->addSelect(DB::raw('priority * 10 + stock as score'))
            ->where('stock', '>', 0)
            ->orWhere('cost', '>', 1000);
    }

    public function columns(): array
    {
        return [
            Column::text('name')->sortable()->searchable()->filterable(),
            Column::text('sku')->searchable()->filterable(),
            Column::number('price')->sortable()->searchable()->filterable()->faceted(),
            Column::number('rating')->sortable()->searchable()->filterable()->faceted(),
            Column::boolean('featured')->sortable()->filterable()->faceted(),
            Column::option('status', ProductStatus::class)->sortable()->searchable()->filterable()->faceted(),
            Column::option('priority', [1 => 'High', 2 => 'Medium', 3 => 'Low'])->sortable()->searchable()->filterable()->faceted(),
            Column::date('released_on')->sortable()->filterable()->faceted(),
            Column::dateTime('published_at')->sortable()->filterable()->faceted(),
            Column::text('category.name')->sortable()->searchable()->filterable(),
            Column::option('tags.name', ['sale' => 'Sale', 'eco' => 'Eco', 'new' => 'New'])->searchable()->filterable()->faceted(),
            Column::number('tags_count')->computed()->sortable()->searchable()->filterable()->faceted(),
            Column::number('score')->computed()->sortable()->filterable()->faceted(),
        ];
    }
}
