<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Cart\Models\CartItem;
use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Models\InventoryMovement;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Notifications\OrderPlacedNotification;
use App\Modules\Shipping\Models\Delivery;
use App\Modules\Stores\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Support\CreatesOrders as Scenario;

uses(RefreshDatabase::class);

it('exige autenticação, e-mail verificado e chave de idempotência', function () {
    Scenario::checkout($this)->assertUnauthorized();

    Sanctum::actingAs(User::factory()->unverified()->create());
    Scenario::checkout($this)->assertForbidden();

    Sanctum::actingAs(User::factory()->create());
    $this->postJson('/api/v1/checkout', ['payment_method' => 'cash_on_delivery', 'address' => Scenario::address()])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['idempotency_key']);
});

it('recusa sacola vazia e dados de pagamento ou morada inválidos', function () {
    Sanctum::actingAs(User::factory()->create());

    Scenario::checkout($this)->assertUnprocessable()->assertJsonValidationErrors(['cart']);

    Scenario::checkout($this, ['payment_method' => 'bitcoin'])->assertUnprocessable()->assertJsonValidationErrors(['payment_method']);
    Scenario::checkout($this, ['address' => null])->assertUnprocessable()->assertJsonValidationErrors(['address_id']);
    Scenario::checkout($this, ['address' => Scenario::address(['street' => ''])])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['address.street']);
});

it('cria a encomenda com totais do servidor, morada fixa, pagamento, entrega, stock e e-mail', function () {
    Notification::fake();
    Sanctum::actingAs($user = User::factory()->create());
    $variant = Scenario::variant('tenis', stock: 10, price: 2_850_000);
    Scenario::addToCart($this, 'tenis', 3);

    $response = Scenario::checkout($this)->assertCreated();

    expect($response->json('data.number'))->toMatch('/^SH-\d{4}-\d{6}$/');
    $response
        ->assertJsonPath('data.status', 'placed')
        ->assertJsonPath('data.subtotal.amount', 8_550_000)
        ->assertJsonPath('data.total.amount', 8_550_000)
        ->assertJsonPath('data.shipping.amount', 0)
        ->assertJsonPath('data.payment.method', 'cash_on_delivery')
        ->assertJsonPath('data.payment.status', 'pending')
        ->assertJsonPath('data.delivery.status', 'awaiting_courier')
        ->assertJsonPath('data.shipping_address.province', 'Luanda')
        ->assertJsonPath('data.shipping_address.phone', '+244923456789')
        ->assertJsonPath('data.can_cancel', true)
        ->assertJsonCount(1, 'data.stores')
        ->assertJsonPath('data.stores.0.items.0.quantity', 3)
        ->assertJsonPath('data.stores.0.items.0.line_total.amount', 8_550_000);

    expect($response->json('data.delivery.code'))->toMatch('/^\d{6}$/');

    // stock desce, fica registado, o produto é recalculado e a sacola esvazia
    expect($variant->fresh()->stock_on_hand)->toBe(7)
        ->and($variant->product->fresh()->stock_total)->toBe(7)
        ->and(InventoryMovement::query()->where('variant_id', $variant->id)->value('quantity'))->toBe(-3)
        ->and(CartItem::query()->count())->toBe(0)
        ->and(Delivery::query()->count())->toBe(1);

    Notification::assertSentTo($user, OrderPlacedNotification::class);
});

it('divide a compra em sub-encomendas por loja', function () {
    Sanctum::actingAs(User::factory()->create());
    $storeA = Store::factory()->create(['name' => 'Loja A']);
    $storeB = Store::factory()->create(['name' => 'Loja B']);
    Scenario::variant('a1', price: 1_000_000, store: $storeA);
    Scenario::variant('a2', price: 500_000, store: $storeA);
    Scenario::variant('b1', price: 2_000_000, store: $storeB);
    Scenario::addToCart($this, 'a1', 1);
    Scenario::addToCart($this, 'a2', 2);
    Scenario::addToCart($this, 'b1', 1);

    $response = Scenario::checkout($this)->assertCreated()->assertJsonCount(2, 'data.stores');

    $bySubtotal = collect($response->json('data.stores'))->mapWithKeys(fn ($s) => [$s['store']['name'] => $s['subtotal']['amount']]);

    expect($bySubtotal->all())->toBe(['Loja A' => 2_000_000, 'Loja B' => 2_000_000])
        ->and($response->json('data.total.amount'))->toBe(4_000_000);
});

it('é idempotente: repetir o pedido devolve a mesma encomenda sem repetir efeitos', function () {
    Sanctum::actingAs(User::factory()->create());
    $variant = Scenario::variant('tenis', stock: 10);
    Scenario::addToCart($this, 'tenis', 3);

    $first = Scenario::checkout($this, key: 'mesma-chave-0001')->assertCreated();
    $second = Scenario::checkout($this, key: 'mesma-chave-0001')->assertOk();

    expect($second->json('data.number'))->toBe($first->json('data.number'))
        ->and($second->json('data.delivery.code'))->toBe($first->json('data.delivery.code'))
        ->and(Order::query()->count())->toBe(1)
        ->and($variant->fresh()->stock_on_hand)->toBe(7);
});

it('recusa a compra se o stock acabou entretanto e não altera nada', function () {
    Sanctum::actingAs(User::factory()->create());
    $variant = Scenario::variant('tenis', stock: 10);
    Scenario::addToCart($this, 'tenis', 5);
    $variant->forceFill(['stock_on_hand' => 3])->save();

    Scenario::checkout($this)->assertUnprocessable()->assertJsonValidationErrors(['items']);

    expect(Order::query()->count())->toBe(0)
        ->and($variant->fresh()->stock_on_hand)->toBe(3)
        ->and(CartItem::query()->count())->toBe(1);
});

it('usa uma morada guardada e recusa a de outro utilizador ou as duas formas juntas', function () {
    Sanctum::actingAs(User::factory()->create());
    $addressId = $this->postJson('/api/v1/me/addresses', Scenario::address(['municipality' => 'Viana']))->json('data.id');
    Scenario::variant('tenis');
    Scenario::addToCart($this, 'tenis', 1);

    Scenario::checkout($this, ['address' => null, 'address_id' => $addressId])
        ->assertCreated()
        ->assertJsonPath('data.shipping_address.municipality', 'Viana');

    Scenario::checkout($this, ['address_id' => $addressId], 'outra-chave-0002')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['address_id']);

    Sanctum::actingAs(User::factory()->create());
    Scenario::addToCart($this, 'tenis', 1);
    Scenario::checkout($this, ['address' => null, 'address_id' => $addressId], 'chave-de-outro-0003')->assertNotFound();
});

it('guarda a morada nova quando pedido e mantém a morada da encomenda mesmo que ela mude depois', function () {
    Sanctum::actingAs($user = User::factory()->create());
    Scenario::variant('tenis');
    Scenario::addToCart($this, 'tenis', 1);

    $order = Scenario::checkout($this, ['save_address' => true])->assertCreated();
    $addressId = $this->getJson('/api/v1/me/addresses')->assertJsonCount(1, 'data')->json('data.0.id');

    $this->putJson("/api/v1/me/addresses/{$addressId}", Scenario::address(['street' => 'Rua completamente diferente']))->assertOk();

    $this->getJson('/api/v1/me/orders/'.$order->json('data.number'))
        ->assertJsonPath('data.shipping_address.street', 'Rua 5, casa 12');
});

it('lista e mostra só as encomendas do próprio utilizador', function () {
    Sanctum::actingAs(User::factory()->create());
    Scenario::variant('tenis');
    Scenario::addToCart($this, 'tenis', 1);
    $number = Scenario::checkout($this)->json('data.number');

    $this->getJson('/api/v1/me/orders')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.number', $number);
    $this->getJson("/api/v1/me/orders/{$number}")->assertOk()->assertJsonPath('data.number', $number);

    Sanctum::actingAs(User::factory()->create());
    $this->getJson('/api/v1/me/orders')->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/me/orders/{$number}")->assertNotFound();
    $this->postJson("/api/v1/me/orders/{$number}/cancel")->assertNotFound();
});

it('cancela a encomenda, devolve o stock e não deixa cancelar duas vezes', function () {
    Sanctum::actingAs(User::factory()->create());
    $variant = Scenario::variant('tenis', stock: 10);
    Scenario::addToCart($this, 'tenis', 4);
    $number = Scenario::checkout($this)->json('data.number');
    expect($variant->fresh()->stock_on_hand)->toBe(6);

    $this->postJson("/api/v1/me/orders/{$number}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled')
        ->assertJsonPath('data.payment.status', 'cancelled')
        ->assertJsonPath('data.delivery.status', 'cancelled')
        ->assertJsonPath('data.delivery.code', null)
        ->assertJsonPath('data.can_cancel', false);

    expect($variant->fresh()->stock_on_hand)->toBe(10)
        ->and(Product::query()->where('slug', 'tenis')->value('stock_total'))->toBe(10);

    $this->postJson("/api/v1/me/orders/{$number}/cancel")->assertUnprocessable();
});
