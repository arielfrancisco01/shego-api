<?php

declare(strict_types=1);

namespace App\Modules\Stores\Models;

use App\Modules\Catalog\Models\Product;
use App\Modules\Stores\Enums\StoreStatus;
use App\Shared\Concerns\HasPublicId;
use Database\Factories\StoreFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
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
        'slug', 'name', 'description', 'phone', 'pickup_address', 'pickup_reference',
        'country_code', 'currency', 'status',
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
}
