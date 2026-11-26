<?php

declare(strict_types=1);

namespace App\Modules\Orders\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Linha de encomenda com *snapshot*: não muda se o produto for editado depois.
 *
 * @property int $id
 * @property int $seller_order_id
 * @property int $product_id
 * @property int $variant_id
 * @property string $product_slug
 * @property string $name
 * @property string $sku
 * @property int $unit_price_amount
 * @property int $quantity
 * @property int $line_total_amount
 * @property int|null $commission_rate_bps
 * @property int|null $commission_amount
 */
class OrderItem extends Model
{
    protected $fillable = [
        'seller_order_id', 'product_id', 'variant_id', 'product_slug', 'name', 'sku',
        'unit_price_amount', 'quantity', 'line_total_amount', 'commission_rate_bps', 'commission_amount',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'unit_price_amount' => 'integer',
            'quantity' => 'integer',
            'line_total_amount' => 'integer',
            'commission_rate_bps' => 'integer',
            'commission_amount' => 'integer',
        ];
    }

    /** @return BelongsTo<SellerOrder, $this> */
    public function sellerOrder(): BelongsTo
    {
        return $this->belongsTo(SellerOrder::class);
    }
}
