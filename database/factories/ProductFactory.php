<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Stores\Models\Store;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = fake()->unique()->words(3, true);

        return [
            'store_id' => Store::factory(),
            'category_id' => Category::factory(),
            'slug' => Str::slug($name).'-'.fake()->unique()->numerify('####'),
            'name' => ucfirst($name),
            'description' => fake()->sentence(12),
            'condition' => 'new',
            'status' => 'active',
            'is_featured' => false,
            'price_amount' => 2_850_000,
            'compare_at_amount' => null,
            'currency' => 'AOA',
            'stock_total' => 10,
            'rating_avg' => 4.5,
            'rating_count' => 10,
            'sold_count' => 5,
            'published_at' => now()->subDay(),
        ];
    }

    public function draft(): static
    {
        return $this->state(['status' => 'draft']);
    }

    public function unpublished(): static
    {
        return $this->state(['published_at' => null]);
    }
}
