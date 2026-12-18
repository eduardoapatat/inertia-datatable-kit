<?php

declare(strict_types=1);

namespace Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Tests\Fixtures\Enums\ProductStatus;
use Tests\Fixtures\Factories\ProductFactory;

/**
 * @property int $id
 * @property string $name
 * @property string|null $sku
 * @property int|null $price
 * @property int $stock
 * @property bool|int|null $featured no cast on purpose: the kit must normalize it
 * @property string|float|null $rating no cast on purpose: the kit must normalize it
 * @property ProductStatus|null $status
 * @property int|null $priority
 * @property string|null $shelf
 * @property string|null $released_on no cast on purpose: the kit must normalize it
 * @property string|null $published_at no cast on purpose: the kit must normalize it
 * @property int $cost
 */
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    protected $guarded = [];

    protected $casts = ['status' => ProductStatus::class];

    protected static function newFactory(): ProductFactory
    {
        return ProductFactory::new();
    }
}
