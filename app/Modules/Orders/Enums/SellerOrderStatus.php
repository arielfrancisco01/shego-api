<?php

declare(strict_types=1);

namespace App\Modules\Orders\Enums;

enum SellerOrderStatus: string
{
    case Pending = 'pending';
    case PickedUp = 'picked_up';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';
}
