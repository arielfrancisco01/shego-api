<?php

declare(strict_types=1);

namespace App\Modules\Identity\Enums;

enum UserRole: string
{
    case Customer = 'customer';
    case Courier = 'courier';
    case Support = 'support';
    case Admin = 'admin';
    case Seller = 'seller';
}
