<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Models\Category;
use App\Modules\Orders\Models\SellerOrder;
use App\Modules\Stores\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

it('o vendedor envia, lista e apaga imagens do produto, com limites', function () {
    Storage::fake('public');
    $store = Store::factory()->create();
    $seller = User::factory()->create();
    $store->users()->attach($seller->id, ['role' => 'owner']);
    $seller->forceFill(['role' => 'seller'])->save();
    Category::factory()->create(['slug' => 'moda']);

    Sanctum::actingAs($seller->fresh());
    $base = "/api/v1/seller/stores/{$store->public_id}";
    $id = $this->postJson("{$base}/products", ['name' => 'Camisa', 'description' => 'x', 'category' => 'moda', 'price_amount' => 1000, 'stock_total' => 1])->json('data.public_id');
    $url = "{$base}/products/{$id}/images";

    $this->postJson($url, ['image' => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')])->assertUnprocessable();
    $this->postJson($url, ['image' => UploadedFile::fake()->image('pequena.jpg', 50, 50)])->assertUnprocessable();
    $this->postJson($url, ['image' => UploadedFile::fake()->image('grande.jpg', 600, 600)->size(4000)])->assertUnprocessable();

    $image = $this->postJson($url, ['image' => UploadedFile::fake()->image('ok.jpg', 600, 600)])->assertCreated()->json('data');
    Storage::disk('public')->assertExists("products/{$id}/".basename($image['url']));
    $this->getJson("{$base}/products")->assertJsonPath('data.0.images.0.id', $image['id']);

    $second = $this->postJson($url, ['image' => UploadedFile::fake()->image('b.jpg', 600, 600)])->assertCreated()->json('data');
    $this->putJson("{$url}/{$second['id']}/cover")->assertOk()->assertJsonPath('data.0.id', $second['id'])->assertJsonPath('data.1.id', $image['id']);
    $this->getJson("{$base}/products")->assertJsonPath('data.0.images.0.id', $second['id']);
    $this->deleteJson("{$url}/{$second['id']}")->assertNoContent();

    $this->deleteJson("{$url}/{$image['id']}")->assertNoContent();
    Storage::disk('public')->assertMissing("products/{$id}/".basename($image['url']));

    foreach (range(1, 6) as $n) {
        $this->postJson($url, ['image' => UploadedFile::fake()->image("{$n}.png", 300, 300)])->assertCreated();
    }
    $this->postJson($url, ['image' => UploadedFile::fake()->image('7.png', 300, 300)])->assertUnprocessable();

    Sanctum::actingAs(User::factory()->create());
    $this->postJson($url, ['image' => UploadedFile::fake()->image('x.jpg', 300, 300)])->assertForbidden();
});
