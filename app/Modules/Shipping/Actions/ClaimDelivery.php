<?php

declare(strict_types=1);

namespace App\Modules\Shipping\Actions;

use App\Models\User;
use App\Modules\Orders\Actions\RecordOrderEvent;
use App\Modules\Shipping\Enums\DeliveryStatus;
use App\Modules\Shipping\Models\Delivery;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class ClaimDelivery
{
    public function __construct(private readonly RecordOrderEvent $recordEvent) {}

    /** O primeiro entregador a reclamar fica com a entrega (actualização atómica). */
    public function handle(User $courier, Delivery $delivery): Delivery
    {
        $claimed = Delivery::query()
            ->whereKey($delivery->id)
            ->where('status', DeliveryStatus::AwaitingCourier->value)
            ->whereNull('courier_id')
            ->update([
                'status' => DeliveryStatus::Assigned->value,
                'courier_id' => $courier->id,
                'assigned_at' => now(),
            ]);

        if ($claimed === 0) {
            throw new ConflictHttpException('Esta entrega já foi atribuída a outro entregador.');
        }

        $delivery->refresh();
        $this->recordEvent->handle(
            $delivery->order, 'delivery_assigned', DeliveryStatus::AwaitingCourier->value, DeliveryStatus::Assigned->value, $courier,
        );

        return $delivery;
    }
}
