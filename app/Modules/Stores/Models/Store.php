<?php

declare(strict_types=1);

namespace App\Modules\Stores\Models;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Stores\Enums\HubStatus;
use App\Modules\Stores\Enums\StoreStatus;
use App\Shared\Concerns\HasPublicId;
use Database\Factories\StoreFactory;
use App\Modules\Orders\Models\SellerOrder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $public_id
 * @property string $slug
 * @property string $name
 * @property string|null $description
 * @property string|null $phone
 * @property string|null $pickup_address
 * @property string|null $pickup_reference
 * @property string $country_code
 * @property string $currency
 * @property StoreStatus $status
 */
class Store extends Model
{
    /** @use HasFactory<StoreFactory> */
    use HasFactory, HasPublicId, SoftDeletes;

    protected $fillable = [
        'commercial_hub_id',
        'slug',
        'name',
        'description',
        'phone',
        'pickup_address',
        'pickup_reference',
        'country_code',
        'currency',
        'status',
    ];

    protected $attributes = [
        'country_code' => 'AO',
        'currency' => 'AOA',
        'status' => 'active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => StoreStatus::class];
    }

    /** @return HasMany<Product, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    protected static function newFactory(): StoreFactory
    {
        return StoreFactory::new();
    }

    /** @return HasMany<SellerOrder, $this> */
    public function sellerOrders(): HasMany
    {
        return $this->hasMany(SellerOrder::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'store_user')->withPivot('role')->withTimestamps();
    }

    /** @return BelongsTo<CommercialHub, $this> */
    public function hub(): BelongsTo
    {
        return $this->belongsTo(CommercialHub::class, 'commercial_hub_id');
    }

    /** Só vende uma loja ativa que pertença a um polo comercial ativo. */
    public function canSell(): bool
    {
        return $this->status === StoreStatus::Active && $this->hub?->status === HubStatus::Active;
    }

    public function isOwnedBy(int $userId): bool
    {
        return $this->users()
            ->wherePivot('role', 'owner')
            ->where('users.id', $userId)
            ->exists();
    }
}
