<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Enums;

enum ProductCondition: string
{
    case New = 'new';
    case Used = 'used';
    case Refurbished = 'refurbished';
}
