<?php

declare(strict_types=1);

namespace App\Modules\Orders\Models;

use App\Modules\Orders\Enums\SellerOrderStatus;
use App\Modules\Stores\Models\Store;
use App\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $public_id
 * @property int $order_id
 * @property int $store_id
 * @property SellerOrderStatus $status
 * @property int $subtotal_amount
 * @property int|null $commission_amount
 * @property Carbon|null $picked_up_at
 * @property-read Order $order
 * @property-read Store $store
 */
class SellerOrder extends Model
{
    use HasPublicId;

    protected $fillable = ['order_id', 'store_id', 'status', 'subtotal_amount', 'commission_amount', 'picked_up_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => SellerOrderStatus::class,
            'subtotal_amount' => 'integer',
            'commission_amount' => 'integer',
            'picked_up_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }
}
