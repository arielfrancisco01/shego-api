<?php

declare(strict_types=1);

namespace App\Modules\Shipping\Actions;

use App\Models\User;
use App\Modules\Orders\Actions\RecordOrderEvent;
use App\Modules\Orders\Enums\SellerOrderStatus;
use App\Modules\Orders\Models\SellerOrder;
use App\Modules\Shipping\Enums\DeliveryStatus;
use App\Modules\Shipping\Models\Delivery;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RecordPickup
{
    public function __construct(private readonly RecordOrderEvent $recordEvent) {}

    /** O entregador confirma que recolheu os produtos de uma loja. À última, a entrega passa a "em trânsito". */
    public function handle(User $courier, Delivery $delivery, SellerOrder $sellerOrder): void
    {
        DB::transaction(function () use ($courier, $delivery, $sellerOrder): void {
            $delivery = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
            $sellerOrder = SellerOrder::query()->whereKey($sellerOrder->id)->lockForUpdate()->firstOrFail();

            $valid = $delivery->courier_id === $courier->id
                && in_array($delivery->status, [DeliveryStatus::Assigned, DeliveryStatus::InTransit], true)
                && $sellerOrder->order_id === $delivery->order_id
                && $sellerOrder->status === SellerOrderStatus::Pending;

            if (! $valid) {
                throw ValidationException::withMessages(['pickup' => ['Esta recolha não é possível.']]);
            }

            $order = $delivery->order;
            $this->recordEvent->handle(
                $order, 'seller_order_picked_up', SellerOrderStatus::Pending->value, SellerOrderStatus::PickedUp->value, $courier, $sellerOrder,
            );
            $sellerOrder->forceFill(['status' => SellerOrderStatus::PickedUp->value, 'picked_up_at' => now()])->save();

            $stillPending = $order->sellerOrders()->where('status', SellerOrderStatus::Pending->value)->exists();

            if (! $stillPending) {
                $this->recordEvent->handle(
                    $order, 'delivery_in_transit', $delivery->status->value, DeliveryStatus::InTransit->value, $courier,
                );
                $delivery->forceFill(['status' => DeliveryStatus::InTransit->value])->save();
            }
        });
    }
}
