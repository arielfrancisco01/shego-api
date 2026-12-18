<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Modules\Catalog\Enums\ProductCondition;
use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Stores\Enums\HubStatus;
use App\Modules\Stores\Enums\StoreStatus;
use App\Modules\Stores\Models\Store;
use App\Shared\Concerns\HasPublicId;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $public_id
 * @property int $store_id
 * @property int $category_id
 * @property string $slug
 * @property string $name
 * @property string $description
 * @property string|null $brand
 * @property ProductCondition $condition
 * @property ProductStatus $status
 * @property bool $is_featured
 * @property int $price_amount
 * @property int|null $compare_at_amount
 * @property string $currency
 * @property int $stock_total
 * @property float $rating_avg
 * @property int $rating_count
 * @property int $sold_count
 * @property Carbon|null $published_at
 */
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, HasPublicId, SoftDeletes;

    protected $fillable = [
        'store_id', 'category_id', 'slug', 'name', 'description', 'brand', 'condition', 'status',
        'is_featured', 'price_amount', 'compare_at_amount', 'currency', 'stock_total',
        'rating_avg', 'rating_count', 'sold_count', 'published_at',
    ];

    protected $attributes = [
        'condition' => 'new',
        'status' => 'draft',
        'currency' => 'AOA',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'condition' => ProductCondition::class,
            'status' => ProductStatus::class,
            'is_featured' => 'boolean',
            'price_amount' => 'integer',
            'compare_at_amount' => 'integer',
            'stock_total' => 'integer',
            'rating_avg' => 'float',
            'rating_count' => 'integer',
            'sold_count' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    /**
     * Produtos visíveis na montra: activos, já publicados e de lojas activas.
     *
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query
            ->where('products.status', ProductStatus::Active->value)
            ->whereNotNull('products.published_at')
            ->where('products.published_at', '<=', now())
            ->whereHas('store', fn (Builder $store) => $store
                ->where('status', StoreStatus::Active->value)
                ->whereHas('hub', fn (Builder $hub) => $hub->where('status', HubStatus::Active->value)));
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return HasMany<ProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('position')->orderBy('id');
    }

    /** @return MorphMany<Media, $this> */
    public function images(): MorphMany
    {
        return $this->morphMany(Media::class, 'model')
            ->where('collection', 'images')
            ->orderBy('position')
            ->orderBy('id');
    }

    protected static function newFactory(): ProductFactory
    {
        return ProductFactory::new();
    }
}
