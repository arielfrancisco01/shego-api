<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Models\Category;
use App\Modules\Orders\Models\SellerOrder;
use App\Modules\Stores\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\CreatesOrders as Scenario;

uses(RefreshDatabase::class);

function admin(): User
{
    $user = User::factory()->create();
    $user->forceFill(['role' => 'admin'])->save();

    return $user;
}

it('só o administrador acede à área de administração', function () {
    Sanctum::actingAs(User::factory()->create());
    $this->getJson('/api/v1/admin/dashboard')->assertForbidden();

    Sanctum::actingAs(admin());
    foreach (['dashboard', 'users', 'stores', 'products', 'categories', 'orders', 'commissions', 'payments'] as $page) {
        $this->getJson("/api/v1/admin/{$page}")->assertOk();
    }
});

it('suspende utilizadores e não deixa o administrador alterar-se a si próprio', function () {
    $admin = admin();
    $user = User::factory()->create();
    Sanctum::actingAs($admin);

    $this->putJson("/api/v1/admin/users/{$user->public_id}", ['status' => 'blocked'])->assertOk();
    expect($user->fresh()->status->value)->toBe('blocked');

    $this->putJson("/api/v1/admin/users/{$admin->public_id}", ['status' => 'blocked'])->assertUnprocessable();
});

it('associa um vendedor à loja e esse vendedor gere o produto e o stock', function () {
    $store = Store::factory()->create();
    $seller = User::factory()->create();
    Category::factory()->create(['slug' => 'moda']);

    Sanctum::actingAs(admin());
    $this->putJson("/api/v1/admin/stores/{$store->public_id}/members", ['email' => $seller->email])->assertOk();
    expect($seller->fresh()->role->value)->toBe('seller');

    Sanctum::actingAs($seller->fresh());
    $base = "/api/v1/seller/stores/{$store->public_id}";
    $this->getJson("/api/v1/seller/dashboard?store={$store->public_id}")->assertOk();
    $id = $this->postJson("{$base}/products", [
        'name' => 'Camisa', 'description' => 'Algodão', 'category' => 'moda',
        'price_amount' => 500000, 'stock_total' => 3,
    ])->assertCreated()->json('data.public_id');
    $this->putJson("{$base}/products/{$id}", ['status' => 'active'])->assertOk();
    $this->postJson("{$base}/products/{$id}/stock", ['delta' => 2, 'reason' => 'manual'])
        ->assertOk()->assertJsonPath('data.stock_total', 5);
    $this->getJson("{$base}/products")->assertOk();
    $this->getJson("{$base}/inventory")->assertOk();
    $this->getJson("{$base}/orders")->assertOk();

    Sanctum::actingAs(User::factory()->create());
    $this->getJson("{$base}/products")->assertForbidden();
});

it('guarda a taxa de comissão e aplica-a às encomendas novas', function () {
    Scenario::variant('camisa', price: 1_000_000);

    Sanctum::actingAs(admin());
    $this->putJson('/api/v1/admin/commissions/rate', ['rate_bps' => 1000])->assertOk();
    $this->getJson('/api/v1/admin/commissions')->assertJsonPath('data.default_rate_bps', 1000);

    Sanctum::actingAs(User::factory()->create());
    Scenario::addToCart($this, 'camisa', 2);
    Scenario::checkout($this)->assertCreated();

    expect((int) SellerOrder::query()->sole()->commission_amount)->toBe(200_000);
});
