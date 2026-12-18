<?php

declare(strict_types=1);

namespace Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string|null $name
 * @property bool $active
 */
class Tag extends Model
{
    public $timestamps = false;

    protected $guarded = [];
}
