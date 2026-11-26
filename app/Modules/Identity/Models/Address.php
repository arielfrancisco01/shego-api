<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Models\User;
use App\Modules\Geo\Models\Province;
use App\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $public_id
 * @property int $user_id
 * @property string|null $label
 * @property string $recipient_name
 * @property string $phone
 * @property int $province_id
 * @property string $municipality
 * @property string|null $neighbourhood
 * @property string $street
 * @property string|null $reference
 * @property float|null $latitude
 * @property float|null $longitude
 * @property bool $is_default
 * @property-read Province $province
 */
class Address extends Model
{
    use HasPublicId, SoftDeletes;

    protected $fillable = [
        'user_id',
        'label',
        'recipient_name',
        'phone',
        'province_id',
        'municipality',
        'neighbourhood',
        'street',
        'reference',
        'latitude',
        'longitude',
        'is_default',
    ];
    
    protected $attributes = ['is_default' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float', 'is_default' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Province, $this> */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    /**
     * Cópia imutável usada nas encomendas: mudar ou apagar a morada não altera encomendas antigas.
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return [
            'recipient_name' => $this->recipient_name,
            'phone' => $this->phone,
            'province' => $this->province->name,
            'province_slug' => $this->province->slug,
            'municipality' => $this->municipality,
            'neighbourhood' => $this->neighbourhood,
            'street' => $this->street,
            'reference' => $this->reference,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
        ];
    }
}
