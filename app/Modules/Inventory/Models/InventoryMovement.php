<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Registo de movimentos de stock (só inserções).
 *
 * @property int $id
 * @property int $variant_id
 * @property string $type
 * @property int $quantity
 * @property string|null $reference_type
 * @property int|null $reference_id
 * @property int|null $actor_id
 * @property string|null $note
 */
class InventoryMovement extends Model
{
    public const UPDATED_AT = null;

    public const SALE = 'sale';

    public const CANCEL_RETURN = 'cancel_return';

    protected $fillable = ['variant_id', 'type', 'quantity', 'reference_type', 'reference_id', 'actor_id', 'note'];
}
