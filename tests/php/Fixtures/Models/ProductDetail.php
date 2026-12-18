<?php

declare(strict_types=1);

namespace Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $product_id
 * @property int|null $weight
 * @property bool|int|null $fragile no cast on purpose: the kit must normalize it
 * @property string|null $finish
 * @property string|null $expires_on
 */
class ProductDetail extends Model
{
    public $timestamps = false;

    protected $guarded = [];
}
