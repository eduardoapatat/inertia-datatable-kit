<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tables;

use App\DataTable\Column;
use App\DataTable\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Tests\Fixtures\Enums\ProductStatus;
use Tests\Fixtures\Models\Product;

/**
 * A faceted column of every type that takes facets, two of them from relations, over a query
 * with its own orWhere. Optionally in another time zone or named.
 */
final class FacetsTable extends DataTable
{
    public function __construct(
        private readonly ?string $zone = null,
        private readonly ?string $tableName = null,
    ) {}

    public function name(): ?string
    {
        return $this->tableName;
    }

    public function timezone(): string
    {
        return $this->zone ?? parent::timezone();
    }

    public function query(): Builder
    {
        return Product::query()->where('stock', '>', 0)->orWhere('cost', '>', 1000);
    }

    public function columns(): array
    {
        return [
            Column::text('name')->searchable()->filterable(),
            Column::option('status', ProductStatus::class)->filterable()->faceted(),
            Column::option('priority', [1 => 'High', 2 => 'Medium', 3 => 'Low'])->filterable()->faceted(),
            Column::boolean('featured')->filterable()->faceted(),
            Column::number('price')->filterable()->faceted(),
            Column::number('rating')->filterable()->faceted(),
            Column::date('released_on')->filterable()->faceted(),
            Column::dateTime('published_at')->filterable()->faceted(),
            Column::option('activeCategory.name', ['Muebles' => 'Muebles', 'Luz' => 'Luz'])->filterable()->faceted(),
            Column::number('detail.weight')->filterable()->faceted(),
        ];
    }
}
