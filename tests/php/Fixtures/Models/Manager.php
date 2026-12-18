<?php

declare(strict_types=1);

namespace Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $category_id
 * @property string|null $name
 */
class Manager extends Model
{
    public $timestamps = false;

    protected $guarded = [];
}
