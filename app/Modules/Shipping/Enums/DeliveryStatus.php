<?php

declare(strict_types=1);

namespace App\Modules\Shipping\Enums;

enum DeliveryStatus: string
{
    case AwaitingCourier = 'awaiting_courier';
    case Assigned = 'assigned';
    case InTransit = 'in_transit';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';
}
