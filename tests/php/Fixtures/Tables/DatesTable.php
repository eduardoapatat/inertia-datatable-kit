<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tables;

use App\DataTable\Column;
use App\DataTable\DataTable;
use Illuminate\Database\Eloquent\Builder;
use Tests\Fixtures\Models\Product;

/**
 * A date and a datetime column, read as the database gives them or through Eloquent's casts,
 * with the days of the filters in the app's time zone or in another one.
 */
final class DatesTable extends DataTable
{
    public function __construct(
        private readonly ?string $zone = null,
        private readonly bool $withCasts = false,
    ) {}

    public function timezone(): string
    {
        return $this->zone ?? parent::timezone();
    }

    public function query(): Builder
    {
        $query = Product::query();

        return $this->withCasts ? $query->withCasts(['released_on' => 'date', 'published_at' => 'datetime']) : $query;
    }

    public function columns(): array
    {
        return [
            Column::text('name')->sortable(),
            Column::date('released_on')->sortable()->filterable(),
            Column::dateTime('published_at')->sortable()->filterable(),
        ];
    }
}
