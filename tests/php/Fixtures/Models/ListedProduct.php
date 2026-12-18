<?php

declare(strict_types=1);

namespace Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Builder;

/**
 * A product with a global scope of its model, like SoftDeletes: only the cheap ones.
 */
class ListedProduct extends Product
{
    protected $table = 'products';

    protected static function booted(): void
    {
        static::addGlobalScope('listed', fn (Builder $query) => $query->where('price', '<', 50));
    }
}
