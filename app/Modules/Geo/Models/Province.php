<?php

declare(strict_types=1);

namespace App\Modules\Geo\Models;

use Database\Factories\ProvinceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $country_code
 * @property string $slug
 * @property string $name
 */
class Province extends Model
{
    /** @use HasFactory<ProvinceFactory> */
    use HasFactory;

    protected $fillable = ['country_code', 'slug', 'name'];

    protected static function newFactory(): ProvinceFactory
    {
        return ProvinceFactory::new();
    }
}
