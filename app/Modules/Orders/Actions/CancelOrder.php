<?php

declare(strict_types=1);

namespace App\Modules\Orders\Actions;

use App\Models\User;
use App\Modules\Catalog\Actions\RecalculateProductSummary;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Models\InventoryMovement;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\SellerOrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderItem;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Shipping\Enums\DeliveryStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CancelOrder
{
    public function __construct(
        private readonly RecalculateProductSummary $recalculate,
        private readonly RecordOrderEvent $recordEvent,
    ) {}

    /**
     * Cancela uma encomenda enquanto o entregador ainda não recolheu nada, e devolve o stock.
     */
    public function handle(User $actor, Order $order): Order
    {
        return DB::transaction(function () use ($actor, $order): Order {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $delivery = $order->delivery()->lockForUpdate()->firstOrFail();

            $pickedUp = $order->sellerOrders()->where('status', SellerOrderStatus::PickedUp->value)->exists();
            $cancellable = $order->status === OrderStatus::Placed
                && in_array($delivery->status, [DeliveryStatus::AwaitingCourier, DeliveryStatus::Assigned], true)
                && ! $pickedUp;

            if (! $cancellable) {
                throw ValidationException::withMessages([
                    'order' => ['Esta encomenda já não pode ser cancelada.'],
                ]);
            }

            $items = OrderItem::query()
                ->whereIn('seller_order_id', $order->sellerOrders()->select('seller_orders.id'))
                ->get();

            foreach ($items as $item) {
                $variant = ProductVariant::query()->withTrashed()->whereKey($item->variant_id)->lockForUpdate()->first();
                $variant?->increment('stock_on_hand', $item->quantity);

                InventoryMovement::query()->create([
                    'variant_id' => $item->variant_id,
                    'type' => InventoryMovement::CANCEL_RETURN,
                    'quantity' => $item->quantity,
                    'reference_type' => $order->getMorphClass(),
                    'reference_id' => $order->id,
                    'actor_id' => $actor->id,
                ]);
            }

            foreach ($order->sellerOrders as $sellerOrder) {
                $this->recordEvent->handle(
                    $order, 'seller_order_cancelled', $sellerOrder->status->value, SellerOrderStatus::Cancelled->value, $actor, $sellerOrder,
                );
                $sellerOrder->forceFill(['status' => SellerOrderStatus::Cancelled->value])->save();
            }

            $delivery->forceFill(['status' => DeliveryStatus::Cancelled->value])->save();
            $order->payment()->update(['status' => PaymentStatus::Cancelled->value]);

            $this->recordEvent->handle($order, 'order_cancelled', $order->status->value, OrderStatus::Cancelled->value, $actor);
            $order->forceFill(['status' => OrderStatus::Cancelled->value, 'cancelled_at' => now()])->save();

            Product::query()->whereIn('id', $items->pluck('product_id')->unique())->get()
                ->each(fn (Product $product) => $this->recalculate->handle($product));

            return $order;
        });
    }
}
