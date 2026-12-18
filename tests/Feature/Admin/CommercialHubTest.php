<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Models\Category;
use App\Modules\Stores\Models\CommercialHub;
use App\Modules\Stores\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\CreatesOrders as Scenario;

uses(RefreshDatabase::class);

function hubAdmin(): User
{
    $user = User::factory()->create();
    $user->forceFill(['role' => 'admin'])->save();

    return $user;
}

it('só o administrador cadastra polos e lojas, e a loja nasce ligada ao polo', function () {
    Sanctum::actingAs(User::factory()->create());
    $this->postJson('/api/v1/admin/hubs', ['name' => 'Polo Viana'])->assertForbidden();
    $this->postJson('/api/v1/admin/stores', ['name' => 'Loja', 'hub' => 'x'])->assertForbidden();

    Sanctum::actingAs(hubAdmin());
    $hub = $this->postJson('/api/v1/admin/hubs', ['name' => 'Polo Viana'])->assertCreated()->json('data.public_id');
    $owner = User::factory()->create();
    $this->postJson('/api/v1/admin/stores', ['name' => 'Loja Viana', 'hub' => $hub, 'owner_email' => $owner->email])
        ->assertCreated()->assertJsonPath('data.status', 'active');

    expect($owner->fresh()->role->value)->toBe('seller');
    $this->getJson('/api/v1/admin/hubs')->assertOk()->assertJsonPath('data.0.stores_count', 1);
});

it('uma loja sem polo, ou de polo inativo, não vende nem aparece no catálogo', function () {
    Scenario::variant('camisa', price: 100_000);
    $store = Store::query()->sole();
    $this->getJson('/api/v1/products/camisa')->assertOk();

    $store->hub->update(['status' => 'inactive']);
    $this->getJson('/api/v1/products/camisa')->assertNotFound();

    $store->hub->update(['status' => 'active']);
    $store->update(['commercial_hub_id' => null]);
    $this->getJson('/api/v1/products/camisa')->assertNotFound();
});

it('o vendedor de uma loja sem polo ativo não cria produtos nem ajusta stock', function () {
    $hub = CommercialHub::factory()->inactive()->create();
    $store = Store::factory()->create(['commercial_hub_id' => $hub->id]);
    $seller = User::factory()->create();
    $store->users()->attach($seller->id, ['role' => 'owner']);
    $seller->forceFill(['role' => 'seller'])->save();
    Category::factory()->create(['slug' => 'moda']);

    Sanctum::actingAs($seller->fresh());
    $this->getJson('/api/v1/seller/stores')->assertOk()->assertJsonPath('data.0.can_sell', false);
    $this->postJson("/api/v1/seller/stores/{$store->public_id}/products", [
        'name' => 'Camisa', 'description' => 'x', 'category' => 'moda', 'price_amount' => 1000, 'stock_total' => 1,
    ])->assertForbidden();
});

it('não ativa uma loja em polo inativo', function () {
    $hub = CommercialHub::factory()->inactive()->create();
    $store = Store::factory()->create(['commercial_hub_id' => $hub->id, 'status' => 'pending']);

    Sanctum::actingAs(hubAdmin());
    $this->putJson("/api/v1/admin/stores/{$store->public_id}", ['status' => 'active'])->assertUnprocessable();
    $this->putJson("/api/v1/admin/hubs/{$hub->public_id}", ['status' => 'active'])->assertOk();
    $this->putJson("/api/v1/admin/stores/{$store->public_id}", ['status' => 'active'])->assertOk();
});
