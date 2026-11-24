<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Cart\Models\Cart;
use App\Modules\Cart\Models\CartItem;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function stockedVariant(array $product = [], int $stock = 10, int $price = 1_000_000): ProductVariant
{
    $model = Product::factory()->create($product);

    return ProductVariant::factory()->for($model)->create(['price_amount' => $price, 'stock_on_hand' => $stock]);
}

it('exige autenticação em todas as rotas da sacola', function () {
    $this->getJson('/api/v1/cart')->assertUnauthorized();
    $this->putJson('/api/v1/cart/items', ['product' => 'x', 'quantity' => 1])->assertUnauthorized();
    $this->deleteJson('/api/v1/cart')->assertUnauthorized();
    $this->postJson('/api/v1/cart/merge', ['items' => []])->assertUnauthorized();
});

it('devolve uma sacola vazia com subtotal zero', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/cart')
        ->assertOk()
        ->assertJsonPath('data.items', [])
        ->assertJsonPath('data.item_count', 0)
        ->assertJsonPath('data.subtotal', ['amount' => 0, 'currency' => 'AOA']);
});

it('define a quantidade (não soma) usando a variante por omissão', function () {
    Sanctum::actingAs(User::factory()->create());
    $variant = stockedVariant(['slug' => 'tenis-runner'], price: 2_850_000);

    $this->putJson('/api/v1/cart/items', ['product' => 'tenis-runner', 'quantity' => 2])
        ->assertOk()
        ->assertJsonPath('data.items.0.product', 'tenis-runner')
        ->assertJsonPath('data.items.0.variant_id', $variant->public_id)
        ->assertJsonPath('data.items.0.quantity', 2)
        ->assertJsonPath('data.items.0.unit_price.amount', 2_850_000)
        ->assertJsonPath('data.items.0.line_total.amount', 5_700_000);

    $this->putJson('/api/v1/cart/items', ['product' => 'tenis-runner', 'quantity' => 3])
        ->assertJsonPath('data.items.0.quantity', 3)
        ->assertJsonCount(1, 'data.items');

    expect(CartItem::query()->count())->toBe(1);
});

it('calcula subtotal e contagem de itens no servidor', function () {
    Sanctum::actingAs(User::factory()->create());
    stockedVariant(['slug' => 'a'], price: 1_000_000);
    stockedVariant(['slug' => 'b'], price: 250_000);

    $this->putJson('/api/v1/cart/items', ['product' => 'a', 'quantity' => 2]);
    $this->putJson('/api/v1/cart/items', ['product' => 'b', 'quantity' => 4])
        ->assertJsonPath('data.item_count', 6)
        ->assertJsonPath('data.subtotal.amount', 3_000_000);
});

it('aceita uma variante explícita do produto e rejeita variantes de outro produto', function () {
    Sanctum::actingAs(User::factory()->create());
    $product = Product::factory()->create(['slug' => 'camisola']);
    ProductVariant::factory()->for($product)->create(['sku' => 'A', 'stock_on_hand' => 5]);
    $second = ProductVariant::factory()->for($product)->create(['sku' => 'B', 'stock_on_hand' => 5]);
    $other = stockedVariant(['slug' => 'outro']);

    $this->putJson('/api/v1/cart/items', ['product' => 'camisola', 'variant_id' => $second->public_id, 'quantity' => 1])
        ->assertOk()
        ->assertJsonPath('data.items.0.variant_id', $second->public_id);

    $this->putJson('/api/v1/cart/items', ['product' => 'camisola', 'variant_id' => $other->public_id, 'quantity' => 1])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['variant_id']);
});

it('recusa quantidades acima do stock disponível, de produtos esgotados e acima do máximo por linha', function () {
    Sanctum::actingAs(User::factory()->create());
    $variant = stockedVariant(['slug' => 'pouco'], stock: 5);
    $variant->forceFill(['stock_reserved' => 2])->save();
    stockedVariant(['slug' => 'esgotado'], stock: 0);
    stockedVariant(['slug' => 'muito'], stock: 50);

    $this->putJson('/api/v1/cart/items', ['product' => 'pouco', 'quantity' => 4])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['quantity']);

    $this->putJson('/api/v1/cart/items', ['product' => 'pouco', 'quantity' => 3])->assertOk();

    $this->putJson('/api/v1/cart/items', ['product' => 'esgotado', 'quantity' => 1])
        ->assertUnprocessable()
        ->assertJsonPath('errors.quantity.0', 'Este produto está esgotado.');

    $this->putJson('/api/v1/cart/items', ['product' => 'muito', 'quantity' => 11])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['quantity']);
});

it('remove a linha com quantidade 0, mesmo que o produto já não esteja visível', function () {
    Sanctum::actingAs($user = User::factory()->create());
    $variant = stockedVariant(['slug' => 'sai']);
    $this->putJson('/api/v1/cart/items', ['product' => 'sai', 'quantity' => 1]);

    $variant->product->forceFill(['status' => 'inactive'])->save();

    $this->putJson('/api/v1/cart/items', ['product' => 'sai', 'quantity' => 0])
        ->assertOk()
        ->assertJsonPath('data.items', []);

    expect(CartItem::query()->count())->toBe(0);
});

it('responde 404 ao adicionar produtos inexistentes ou não visíveis', function () {
    Sanctum::actingAs(User::factory()->create());
    stockedVariant(['slug' => 'rascunho', 'status' => 'draft']);

    $this->putJson('/api/v1/cart/items', ['product' => 'rascunho', 'quantity' => 1])->assertNotFound();
    $this->putJson('/api/v1/cart/items', ['product' => 'nao-existe', 'quantity' => 1])->assertNotFound();
});

it('omite da sacola as linhas cujo produto deixou de estar visível', function () {
    Sanctum::actingAs(User::factory()->create());
    $hidden = stockedVariant(['slug' => 'escondido']);
    stockedVariant(['slug' => 'visivel']);
    $this->putJson('/api/v1/cart/items', ['product' => 'escondido', 'quantity' => 1]);
    $this->putJson('/api/v1/cart/items', ['product' => 'visivel', 'quantity' => 1]);

    $hidden->product->forceFill(['status' => 'inactive'])->save();

    $this->getJson('/api/v1/cart')
        ->assertOk()
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.product', 'visivel');
});

it('esvazia a sacola', function () {
    Sanctum::actingAs(User::factory()->create());
    stockedVariant(['slug' => 'a']);
    $this->putJson('/api/v1/cart/items', ['product' => 'a', 'quantity' => 2]);

    $this->deleteJson('/api/v1/cart')->assertOk()->assertJsonPath('data.items', []);

    expect(CartItem::query()->count())->toBe(0);
});

it('junta a sacola de visitante somando, limitando ao stock e ignorando linhas inválidas', function () {
    Sanctum::actingAs(User::factory()->create());
    stockedVariant(['slug' => 'a'], stock: 20);
    stockedVariant(['slug' => 'pouco'], stock: 3);
    stockedVariant(['slug' => 'esgotado'], stock: 0);
    stockedVariant(['slug' => 'rascunho', 'status' => 'draft']);
    $this->putJson('/api/v1/cart/items', ['product' => 'a', 'quantity' => 6]);

    $response = $this->postJson('/api/v1/cart/merge', ['items' => [
        ['product' => 'a', 'quantity' => 7],
        ['product' => 'pouco', 'quantity' => 9],
        ['product' => 'esgotado', 'quantity' => 1],
        ['product' => 'rascunho', 'quantity' => 1],
        ['product' => 'nao-existe', 'quantity' => 1],
    ]])->assertOk();

    $byProduct = collect($response->json('data.items'))->pluck('quantity', 'product')->all();

    expect($byProduct)->toBe(['a' => 10, 'pouco' => 3]);
});

it('valida o corpo do merge', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/cart/merge', ['items' => [['product' => 'a', 'quantity' => 0]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['items.0.quantity']);
});

it('mantém a sacola separada por utilizador', function () {
    stockedVariant(['slug' => 'a']);

    Sanctum::actingAs($ana = User::factory()->create());
    $this->putJson('/api/v1/cart/items', ['product' => 'a', 'quantity' => 2]);

    Sanctum::actingAs(User::factory()->create());
    $this->getJson('/api/v1/cart')->assertJsonPath('data.items', []);

    expect(Cart::query()->count())->toBe(2)
        ->and(CartItem::query()->count())->toBe(1);
});
