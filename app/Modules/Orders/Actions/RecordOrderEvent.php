<?php

declare(strict_types=1);

namespace App\Modules\Orders\Actions;

use App\Models\User;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderEvent;
use App\Modules\Orders\Models\SellerOrder;

/** Regista uma mudança de estado no histórico da encomenda. */
final class RecordOrderEvent
{
    public function handle(
        Order $order,
        string $type,
        ?string $from = null,
        ?string $to = null,
        ?User $actor = null,
        ?SellerOrder $sellerOrder = null,
        ?string $note = null,
    ): void {
        OrderEvent::query()->create([
            'order_id' => $order->id,
            'seller_order_id' => $sellerOrder?->id,
            'type' => $type,
            'from_status' => $from,
            'to_status' => $to,
            'actor_id' => $actor?->id,
            'note' => $note,
        ]);
    }
}
