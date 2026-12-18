<?php

declare(strict_types=1);

namespace Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $product_id
 * @property string|null $author
 * @property string|float|null $rating
 * @property string|null $created_on
 */
class Review extends Model
{
    public $timestamps = false;

    protected $guarded = [];
}
