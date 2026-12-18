<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tables;

use App\DataTable\Column;
use App\DataTable\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Tests\Fixtures\Models\Product;

/**
 * Columns from every supported to-one relation, of every type.
 */
final class RelationsTable extends DataTable
{
    public function query(): Builder
    {
        return Product::query();
    }

    public function columns(): array
    {
        return [
            Column::text('name')->sortable()->searchable(),
            Column::text('category.name')->sortable()->searchable()->filterable(),
            Column::text('activeCategory.name')->label('Active category')->sortable()->filterable(),
            Column::number('detail.weight')->sortable()->searchable()->filterable(),
            Column::boolean('detail.fragile')->sortable()->filterable(),
            Column::option('detail.finish', ['matte' => 'Matte', 'gloss' => 'Gloss'])->sortable()->searchable()->filterable(),
            Column::date('detail.expires_on')->sortable()->filterable(),
            Column::text('manager.name')->sortable()->searchable()->filterable(),
            Column::text('image.path')->sortable()->filterable(),
        ];
    }
}
