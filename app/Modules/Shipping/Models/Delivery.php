<?php

declare(strict_types=1);

namespace App\Modules\Shipping\Models;

use App\Models\User;
use App\Modules\Orders\Models\Order;
use App\Modules\Shipping\Enums\DeliveryStatus;
use App\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;

/**
 * @property int $id
 * @property string $public_id
 * @property int $order_id
 * @property int|null $courier_id
 * @property DeliveryStatus $status
 * @property string $delivery_code
 * @property int $code_attempts
 * @property Carbon|null $code_locked_at
 * @property Carbon|null $assigned_at
 * @property Carbon|null $delivered_at
 * @property-read Order $order
 */
class Delivery extends Model
{
    use HasPublicId;

    /** Tentativas erradas do código antes de a entrega ficar bloqueada. */
    public const MAX_CODE_ATTEMPTS = 5;

    protected $fillable = [
        'order_id', 'courier_id', 'status', 'delivery_code', 'code_attempts',
        'code_locked_at', 'assigned_at', 'delivered_at',
    ];

    /** @var list<string> */
    protected $hidden = ['delivery_code'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => DeliveryStatus::class,
            'code_attempts' => 'integer',
            'code_locked_at' => 'datetime',
            'assigned_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'courier_id');
    }

    public static function newCode(): string
    {
        return str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
    }

    public function setCode(string $code): void
    {
        $this->delivery_code = Crypt::encryptString($code);
    }

    public function code(): string
    {
        return Crypt::decryptString($this->delivery_code);
    }

    public function isLocked(): bool
    {
        return $this->code_locked_at !== null;
    }
}
