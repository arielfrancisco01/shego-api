<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Enums;

enum ProductStatus: string
{
    case Draft = 'draft';
    case PendingReview = 'pending_review';
    case Active = 'active';
    case Inactive = 'inactive';
    case Rejected = 'rejected';
}
