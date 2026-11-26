<?php

declare(strict_types=1);

namespace App\Modules\Orders\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Histórico de estados (só inserções).
 *
 * @property int $id
 * @property int $order_id
 * @property int|null $seller_order_id
 * @property string $type
 * @property string|null $from_status
 * @property string|null $to_status
 * @property int|null $actor_id
 * @property string|null $note
 */
class OrderEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['order_id', 'seller_order_id', 'type', 'from_status', 'to_status', 'actor_id', 'note'];
}
