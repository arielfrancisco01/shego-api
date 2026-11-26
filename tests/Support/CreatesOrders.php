<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Geo\Models\Province;
use App\Modules\Stores\Models\Store;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Cenários partilhados pelos testes de encomendas, moradas e entregas. */
final class CreatesOrders
{
    public static function province(string $slug = 'luanda', string $name = 'Luanda'): Province
    {
        return Province::query()->firstOrCreate(['slug' => $slug], ['name' => $name, 'country_code' => 'AO']);
    }

    public static function variant(string $slug, int $stock = 10, int $price = 1_000_000, ?Store $store = null): ProductVariant
    {
        $attributes = ['slug' => $slug, 'name' => ucfirst($slug)];
        $product = $store !== null
            ? Product::factory()->for($store)->create($attributes)
            : Product::factory()->create($attributes);

        return ProductVariant::factory()->for($product)->create([
            'sku' => 'SKU-'.strtoupper($slug),
            'price_amount' => $price,
            'stock_on_hand' => $stock,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function address(array $overrides = []): array
    {
        self::province();

        return array_merge([
            'recipient_name' => 'Ariel Francisco',
            'phone' => '923456789',
            'province' => 'luanda',
            'municipality' => 'Cacuaco',
            'neighbourhood' => 'Kikolo',
            'street' => 'Rua 5, casa 12',
            'reference' => 'Perto da escola',
        ], $overrides);
    }

    public static function addToCart(TestCase $test, string $slug, int $quantity): void
    {
        $test->putJson('/api/v1/cart/items', ['product' => $slug, 'quantity' => $quantity])->assertOk();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function checkout(TestCase $test, array $payload = [], string $key = 'chave-de-teste-0001'): TestResponse
    {
        return $test->postJson(
            '/api/v1/checkout',
            array_merge(['payment_method' => 'cash_on_delivery', 'address' => self::address()], $payload),
            ['Idempotency-Key' => $key],
        );
    }
}
