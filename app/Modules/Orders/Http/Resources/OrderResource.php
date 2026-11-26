<?php

declare(strict_types=1);

namespace App\Modules\Orders\Http\Resources;

use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\SellerOrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderItem;
use App\Modules\Orders\Models\SellerOrder;
use App\Modules\Shipping\Enums\DeliveryStatus;
use App\Shared\Money\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Encomenda vista pelo cliente. O código de entrega só aparece enquanto a entrega está em curso.
 *
 * @mixin Order
 */
final class OrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $currency = $this->currency;
        $delivery = $this->delivery;
        $payment = $this->payment;

        $open = [DeliveryStatus::AwaitingCourier, DeliveryStatus::Assigned, DeliveryStatus::InTransit];
        $anyPickedUp = $this->sellerOrders->contains(fn (SellerOrder $so): bool => $so->status === SellerOrderStatus::PickedUp);
        $canCancel = $this->status === OrderStatus::Placed
            && $delivery !== null
            && in_array($delivery->status, [DeliveryStatus::AwaitingCourier, DeliveryStatus::Assigned], true)
            && ! $anyPickedUp;

        return [
            'number' => $this->number,
            'status' => $this->status->value,
            'placed_at' => $this->placed_at->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'subtotal' => Money::of($this->subtotal_amount, $currency)->toArray(),
            // O custo da entrega é combinado com o entregador (D7): por agora é sempre 0.
            'shipping' => Money::of($this->shipping_amount, $currency)->toArray(),
            'total' => Money::of($this->total_amount, $currency)->toArray(),
            'shipping_address' => $this->shipping_address,
            'payment' => $payment === null ? null : [
                'method' => $payment->method->value,
                'status' => $payment->status->value,
            ],
            'delivery' => $delivery === null ? null : [
                'status' => $delivery->status->value,
                'code' => in_array($delivery->status, $open, true) ? $delivery->code() : null,
                'delivered_at' => $delivery->delivered_at?->toIso8601String(),
            ],
            'can_cancel' => $canCancel,
            'stores' => $this->sellerOrders->map(fn (SellerOrder $sellerOrder): array => [
                'id' => $sellerOrder->public_id,
                'store' => ['slug' => $sellerOrder->store->slug, 'name' => $sellerOrder->store->name],
                'status' => $sellerOrder->status->value,
                'subtotal' => Money::of($sellerOrder->subtotal_amount, $currency)->toArray(),
                'items' => $sellerOrder->items->map(fn (OrderItem $item): array => [
                    'product' => $item->product_slug,
                    'name' => $item->name,
                    'sku' => $item->sku,
                    'quantity' => $item->quantity,
                    'unit_price' => Money::of($item->unit_price_amount, $currency)->toArray(),
                    'line_total' => Money::of($item->line_total_amount, $currency)->toArray(),
                ])->values()->all(),
            ])->values()->all(),
        ];
    }
}
