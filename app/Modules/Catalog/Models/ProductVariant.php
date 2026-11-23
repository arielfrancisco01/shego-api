<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Models;

use App\Shared\Concerns\HasPublicId;
use Database\Factories\ProductVariantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $public_id
 * @property int $product_id
 * @property string $sku
 * @property array<string, string>|null $attributes
 * @property int $price_amount
 * @property int|null $compare_at_amount
 * @property string $currency
 * @property int $stock_on_hand
 * @property int $stock_reserved
 * @property int|null $weight_g
 * @property bool $is_active
 * @property int $position
 */
class ProductVariant extends Model
{
    /** @use HasFactory<ProductVariantFactory> */
    use HasFactory, HasPublicId, SoftDeletes;

    protected $fillable = [
        'product_id', 'sku', 'attributes', 'price_amount', 'compare_at_amount', 'currency',
        'stock_on_hand', 'stock_reserved', 'weight_g', 'is_active', 'position',
    ];

    protected $attributes = [
        'currency' => 'AOA',
        'stock_on_hand' => 0,
        'stock_reserved' => 0,
        'is_active' => true,
        'position' => 0,
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'attributes' => 'array',
            'price_amount' => 'integer',
            'compare_at_amount' => 'integer',
            'stock_on_hand' => 'integer',
            'stock_reserved' => 'integer',
            'weight_g' => 'integer',
            'is_active' => 'boolean',
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Unidades que podem ser vendidas agora. */
    public function available(): int
    {
        return max(0, $this->stock_on_hand - $this->stock_reserved);
    }

    protected static function newFactory(): ProductVariantFactory
    {
        return ProductVariantFactory::new();
    }
}
