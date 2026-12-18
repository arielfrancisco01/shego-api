<?php

declare(strict_types=1);

namespace App\Modules\Stores\Enums;

enum HubStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
}
