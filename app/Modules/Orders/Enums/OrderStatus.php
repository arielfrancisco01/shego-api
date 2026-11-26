<?php

declare(strict_types=1);

namespace App\Modules\Orders\Enums;

enum OrderStatus: string
{
    case Placed = 'placed';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
}
