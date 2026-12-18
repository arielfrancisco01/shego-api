<?php

declare(strict_types=1);

namespace App\Modules\Stores\Models;

use App\Modules\Geo\Models\Province;
use App\Modules\Stores\Enums\HubStatus;
use App\Shared\Concerns\HasPublicId;
use Database\Factories\CommercialHubFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Polo comercial: só lojas de polos cadastrados e ativos podem vender.
 *
 * @property int $id
 * @property string $public_id
 * @property string $slug
 * @property string $name
 * @property int|null $province_id
 * @property HubStatus $status
 */
class CommercialHub extends Model
{
    /** @use HasFactory<CommercialHubFactory> */
    use HasFactory, HasPublicId, SoftDeletes;

    protected $fillable = ['slug', 'name', 'province_id', 'address', 'description', 'status'];

    protected function casts(): array
    {
        return ['status' => HubStatus::class];
    }

    /** @return HasMany<Store, $this> */
    public function stores(): HasMany
    {
        return $this->hasMany(Store::class);
    }

    /** @return BelongsTo<Province, $this> */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    protected static function newFactory(): CommercialHubFactory
    {
        return CommercialHubFactory::new();
    }
}
