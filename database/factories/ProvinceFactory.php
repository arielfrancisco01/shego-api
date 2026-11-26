<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Geo\Models\Province;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Province> */
class ProvinceFactory extends Factory
{
    protected $model = Province::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = 'Província '.fake()->unique()->numerify('###');

        return ['country_code' => 'AO', 'slug' => Str::slug($name), 'name' => $name];
    }
}
