<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tables;

use App\DataTable\Column;
use App\DataTable\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Tests\Fixtures\Models\Product;

/**
 * Columns from every supported to-many relation, over a query with its own orWhere.
 */
final class ToManyTable extends DataTable
{
    public function query(): Builder
    {
        return Product::query()->where('stock', '>', 0)->orWhere('cost', '>', 1000);
    }

    public function columns(): array
    {
        return [
            Column::text('name')->sortable()->searchable(),
            Column::option('tags.name', ['sale' => 'Sale', 'eco' => 'Eco', 'new' => 'New'])->searchable()->filterable()->faceted(),
            Column::option('activeTags.name', ['sale' => 'Sale', 'eco' => 'Eco', 'new' => 'New'])->filterable()->faceted(),
            Column::text('reviews.author')->searchable()->filterable(),
            Column::text('images.path')->filterable(),
            Column::text('managers.name')->searchable()->filterable(),
        ];
    }
}
