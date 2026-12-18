<?php

declare(strict_types=1);

namespace Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $product_id
 * @property string|null $author
 */
class Review extends Model
{
    public $timestamps = false;

    protected $guarded = [];
}
