<?php

declare(strict_types=1);

namespace App\Modules\Shipping\Http\Resources;

use App\Modules\Orders\Models\OrderItem;
use App\Modules\Orders\Models\SellerOrder;
use App\Modules\Shipping\Enums\DeliveryStatus;
use App\Modules\Shipping\Models\Delivery;
use App\Shared\Money\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Entrega vista pelo entregador. Os dados do cliente (nome, telefone, rua) só aparecem
 * depois de a entrega lhe ser atribuída; antes disso vê apenas a província de destino.
 *
 * @mixin Delivery
 */
final class CourierDeliveryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $order = $this->order;
        $address = $order->shipping_address;
        $mine = $this->courier_id !== null
            && $this->courier_id === $request->user()?->getAuthIdentifier()
            && in_array($this->status, [DeliveryStatus::Assigned, DeliveryStatus::InTransit, DeliveryStatus::Delivered], true);

        $payment = $order->payment;

        return [
            'number' => $order->number,
            'status' => $this->status->value,
            'assigned_at' => $this->assigned_at?->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'attempts_left' => max(0, Delivery::MAX_CODE_ATTEMPTS - $this->code_attempts),
            'locked' => $this->isLocked(),
            'payment' => $payment === null ? null : [
                'method' => $payment->method->value,
                'status' => $payment->status->value,
                // Em pagamento na entrega, é o valor a cobrar ao cliente.
                'amount' => Money::of($payment->amount, $payment->currency)->toArray(),
            ],
            'destination' => $mine
                ? $address
                : ['province' => $address['province'] ?? null, 'municipality' => $address['municipality'] ?? null],
            'stops' => $order->sellerOrders->map(fn (SellerOrder $sellerOrder): array => [
                'id' => $sellerOrder->public_id,
                'status' => $sellerOrder->status->value,
                'store' => [
                    'name' => $sellerOrder->store->name,
                    'phone' => $sellerOrder->store->phone,
                    'pickup_address' => $sellerOrder->store->pickup_address,
                    'pickup_reference' => $sellerOrder->store->pickup_reference,
                ],
                'items' => $sellerOrder->items->map(fn (OrderItem $item): array => [
                    'name' => $item->name,
                    'quantity' => $item->quantity,
                ])->values()->all(),
            ])->values()->all(),
        ];
    }
}
