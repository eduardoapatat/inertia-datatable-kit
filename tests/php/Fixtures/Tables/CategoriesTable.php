<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tables;

use App\DataTable\Column;
use App\DataTable\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Tests\Fixtures\Models\Category;

/**
 * A self-referencing relation: categories and their parent category.
 */
final class CategoriesTable extends DataTable
{
    public function query(): Builder
    {
        return Category::query();
    }

    public function columns(): array
    {
        return [
            Column::text('name')->sortable()->searchable()->filterable(),
            Column::text('parent.name')->sortable()->searchable()->filterable(),
        ];
    }
}
