<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Orders\Models\Order;
use App\Modules\Stores\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\CreatesOrders as Scenario;
use Tests\TestCase;

uses(RefreshDatabase::class);

function courierUser(): User
{
    return User::factory()->create(['role' => 'courier']);
}

/** Cliente faz uma compra com produtos de duas lojas. Devolve [número, código]. */
function twoStoreOrder(TestCase $test, ?User $customer = null): array
{
    Sanctum::actingAs($customer ?? User::factory()->create());
    $a = Store::factory()->create(['name' => 'Loja A', 'pickup_address' => 'Rua da Loja A', 'phone' => '+244911111111']);
    $b = Store::factory()->create(['name' => 'Loja B']);
    Scenario::variant('a1', price: 1_000_000, store: $a);
    Scenario::variant('b1', price: 2_000_000, store: $b);
    Scenario::addToCart($test, 'a1', 1);
    Scenario::addToCart($test, 'b1', 2);

    $data = Scenario::checkout($test)->assertCreated()->json('data');

    return [$data['number'], $data['delivery']['code'], collect($data['stores'])->pluck('id')->all()];
}

it('só entregadores acedem às entregas', function () {
    $this->getJson('/api/v1/courier/deliveries')->assertUnauthorized();

    Sanctum::actingAs(User::factory()->create());
    $this->getJson('/api/v1/courier/deliveries')->assertForbidden();
});

it('mostra ao entregador as entregas disponíveis sem dados pessoais do cliente', function () {
    twoStoreOrder($this);

    Sanctum::actingAs(courierUser());
    $response = $this->getJson('/api/v1/courier/deliveries')->assertOk()->assertJsonCount(1, 'data');

    $response
        ->assertJsonPath('data.0.status', 'awaiting_courier')
        ->assertJsonPath('data.0.destination.province', 'Luanda')
        ->assertJsonPath('data.0.payment.method', 'cash_on_delivery')
        ->assertJsonPath('data.0.payment.amount.amount', 5_000_000)
        ->assertJsonCount(2, 'data.0.stops');

    expect($response->json('data.0.destination'))->not->toHaveKey('street')
        ->and($response->json('data.0.destination'))->not->toHaveKey('phone')
        ->and(collect($response->json('data.0.stops'))->pluck('store.pickup_address')->filter()->all())->toBe(['Rua da Loja A']);
});

it('o primeiro entregador a reclamar fica com a entrega', function () {
    [$number] = twoStoreOrder($this);

    Sanctum::actingAs(courierUser());
    $this->postJson("/api/v1/courier/deliveries/{$number}/claim")
        ->assertOk()
        ->assertJsonPath('data.status', 'assigned')
        ->assertJsonPath('data.destination.street', 'Rua 5, casa 12')
        ->assertJsonPath('data.destination.phone', '+244923456789');

    $this->getJson('/api/v1/courier/deliveries?scope=mine')->assertJsonCount(1, 'data');

    Sanctum::actingAs(courierUser());
    $this->postJson("/api/v1/courier/deliveries/{$number}/claim")->assertStatus(409);
    $this->getJson('/api/v1/courier/deliveries')->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/courier/deliveries/{$number}")->assertNotFound();
});

it('segue o percurso completo: recolhas, código errado, código certo e pagamento na entrega', function () {
    [$number, $code, $stores] = twoStoreOrder($this, $customer = User::factory()->create());

    Sanctum::actingAs(courierUser());
    $this->postJson("/api/v1/courier/deliveries/{$number}/claim")->assertOk();

    // ainda não recolheu: não pode confirmar
    $this->postJson("/api/v1/courier/deliveries/{$number}/confirm", ['code' => $code])->assertUnprocessable();

    $this->postJson("/api/v1/courier/deliveries/{$number}/pickups/{$stores[0]}")
        ->assertOk()
        ->assertJsonPath('data.status', 'assigned');
    $this->postJson("/api/v1/courier/deliveries/{$number}/pickups/{$stores[0]}")->assertUnprocessable();
    $this->postJson("/api/v1/courier/deliveries/{$number}/pickups/{$stores[1]}")
        ->assertOk()
        ->assertJsonPath('data.status', 'in_transit');

    $wrong = $code === '000000' ? '111111' : '000000';
    $this->postJson("/api/v1/courier/deliveries/{$number}/confirm", ['code' => $wrong])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['code']);
    $this->postJson("/api/v1/courier/deliveries/{$number}/confirm", ['code' => 'abc'])->assertUnprocessable();

    $this->postJson("/api/v1/courier/deliveries/{$number}/confirm", ['code' => $code])
        ->assertOk()
        ->assertJsonPath('data.status', 'delivered')
        ->assertJsonPath('data.payment.status', 'paid');

    $order = Order::query()->where('number', $number)->firstOrFail();
    expect($order->status->value)->toBe('completed')
        ->and($order->sellerOrders()->where('status', 'delivered')->count())->toBe(2);

    // o cliente já não vê o código
    Sanctum::actingAs($customer);
    $this->getJson("/api/v1/me/orders/{$number}")
        ->assertJsonPath('data.status', 'completed')
        ->assertJsonPath('data.delivery.code', null);
});

it('bloqueia a entrega após 5 códigos errados, mesmo que depois acerte', function () {
    [$number, $code, $stores] = twoStoreOrder($this);

    Sanctum::actingAs(courierUser());
    $this->postJson("/api/v1/courier/deliveries/{$number}/claim");
    foreach ($stores as $store) {
        $this->postJson("/api/v1/courier/deliveries/{$number}/pickups/{$store}")->assertOk();
    }

    $wrong = $code === '000000' ? '111111' : '000000';
    foreach (range(1, 5) as $ignored) {
        $this->postJson("/api/v1/courier/deliveries/{$number}/confirm", ['code' => $wrong])->assertUnprocessable();
    }

    $this->postJson("/api/v1/courier/deliveries/{$number}/confirm", ['code' => $code])->assertStatus(429);
    expect(Order::query()->where('number', $number)->firstOrFail()->status->value)->toBe('placed');
});

it('outro entregador não pode recolher nem confirmar uma entrega que não é sua', function () {
    [$number, $code, $stores] = twoStoreOrder($this);

    Sanctum::actingAs(courierUser());
    $this->postJson("/api/v1/courier/deliveries/{$number}/claim")->assertOk();

    Sanctum::actingAs(courierUser());
    $this->postJson("/api/v1/courier/deliveries/{$number}/pickups/{$stores[0]}")->assertUnprocessable();
    $this->postJson("/api/v1/courier/deliveries/{$number}/confirm", ['code' => $code])->assertUnprocessable();
});

it('o cliente não pode cancelar depois de o entregador recolher', function () {
    [$number, , $stores] = twoStoreOrder($this, $customer = User::factory()->create());

    Sanctum::actingAs(courierUser());
    $this->postJson("/api/v1/courier/deliveries/{$number}/claim")->assertOk();
    $this->postJson("/api/v1/courier/deliveries/{$number}/pickups/{$stores[0]}")->assertOk();

    Sanctum::actingAs($customer);
    $this->getJson("/api/v1/me/orders/{$number}")->assertJsonPath('data.can_cancel', false);
    $this->postJson("/api/v1/me/orders/{$number}/cancel")->assertUnprocessable();
});
