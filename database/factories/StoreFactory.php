<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Stores\Models\CommercialHub;
use App\Modules\Stores\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Store> */
class StoreFactory extends Factory
{
    protected $model = Store::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'slug' => Str::slug($name).'-'.fake()->unique()->numerify('####'),
            'name' => $name,
            'description' => fake()->sentence(),
            'country_code' => 'AO',
            'currency' => 'AOA',
            'commercial_hub_id' => CommercialHub::factory(),
            'status' => 'active',
        ];
    }

    public function suspended(): static
    {
        return $this->state(['status' => 'suspended']);
    }
}
