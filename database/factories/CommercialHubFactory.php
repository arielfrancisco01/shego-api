<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Stores\Models\CommercialHub;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<CommercialHub> */
class CommercialHubFactory extends Factory
{
    protected $model = CommercialHub::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = 'Polo '.fake()->unique()->city();

        return ['slug' => Str::slug($name).'-'.fake()->unique()->numerify('###'), 'name' => $name, 'status' => 'active'];
    }

    public function inactive(): static
    {
        return $this->state(['status' => 'inactive']);
    }
}
