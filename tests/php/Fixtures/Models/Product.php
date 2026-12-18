<?php

declare(strict_types=1);

namespace Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Tests\Fixtures\Enums\ProductStatus;
use Tests\Fixtures\Factories\ProductFactory;

/**
 * @property int $id
 * @property string $name
 * @property int|null $category_id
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

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * The category only while it is active: a constraint of the relation method.
     *
     * @return BelongsTo<Category, $this>
     */
    public function activeCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id')->where('active', true);
    }

    /**
     * @return HasOne<ProductDetail, $this>
     */
    public function detail(): HasOne
    {
        return $this->hasOne(ProductDetail::class);
    }

    /**
     * The manager of the product's category, through categories.
     *
     * @return HasOneThrough<Manager, Category, $this>
     */
    public function manager(): HasOneThrough
    {
        return $this->hasOneThrough(Manager::class, Category::class, 'id', 'category_id', 'category_id', 'id');
    }

    /**
     * @return MorphOne<Image, $this>
     */
    public function image(): MorphOne
    {
        return $this->morphOne(Image::class, 'imageable');
    }

    /**
     * Not a relation: a column on it must be rejected.
     */
    public function label(): string
    {
        return 'label';
    }

    protected static function newFactory(): ProductFactory
    {
        return ProductFactory::new();
    }
}
