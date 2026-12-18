<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tables;

use App\DataTable\Column;
use App\DataTable\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Models\Product;
use Tests\Fixtures\Models\Review;

/**
 * Values the query computes (an aggregate of a relation, a subquery, an expression) next to
 * relation columns, over a query with its own orWhere. Optionally named, sorted by default or
 * with a scope of its own.
 */
final class ComputedTable extends DataTable
{
    public function __construct(
        private readonly ?string $tableName = null,
        private readonly ?string $sort = null,
        private readonly bool $cheapOnly = false,
    ) {}

    public function name(): ?string
    {
        return $this->tableName;
    }

    public function defaultSort(): string
    {
        return $this->sort ?? parent::defaultSort();
    }

    public function query(): Builder
    {
        $query = Product::query()
            ->withCount('reviews')
            ->withSum('reviews', 'rating')
            ->withMax('reviews', 'created_on')
            ->addSelect(['last_author' => Review::query()->select('author')->whereColumn('reviews.product_id', 'products.id')->orderByDesc('reviews.id')->limit(1)])
            ->addSelect(DB::raw('priority * 10 + stock as score'))
            ->where('stock', '>', 0)
            ->orWhere('cost', '>', 1000);

        return $this->cheapOnly ? $query->withGlobalScope('cheap', fn (Builder $cheap) => $cheap->where('products.price', '<', 50)) : $query;
    }

    public function columns(): array
    {
        return [
            Column::text('name')->sortable()->searchable(),
            Column::number('reviews_count')->computed()->sortable()->searchable()->filterable()->faceted(),
            Column::number('reviews_sum_rating')->computed()->sortable()->filterable()->faceted(),
            Column::date('reviews_max_created_on')->computed()->sortable()->filterable()->faceted(),
            Column::text('last_author')->computed()->sortable()->searchable()->filterable(),
            Column::number('score')->computed()->sortable()->filterable(),
            Column::text('category.name')->sortable()->filterable(),
            Column::option('tags.name', ['sale' => 'Sale', 'eco' => 'Eco'])->filterable(),
        ];
    }
}
