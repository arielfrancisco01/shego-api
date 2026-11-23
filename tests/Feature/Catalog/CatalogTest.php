<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\RecalculateProductSummary;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Media;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Stores\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

function names(TestResponse $response): array
{
    return collect($response->json('data'))->pluck('name')->all();
}

it('lista só as categorias activas, por ordem', function () {
    Category::factory()->create(['name' => 'Beleza', 'slug' => 'beleza', 'position' => 2]);
    Category::factory()->create(['name' => 'Moda', 'slug' => 'moda', 'position' => 1]);
    Category::factory()->create(['name' => 'Escondida', 'slug' => 'escondida', 'is_active' => false]);

    $this->getJson('/api/v1/categories')
        ->assertOk()
        ->assertJsonPath('data.0.slug', 'moda')
        ->assertJsonPath('data.1.slug', 'beleza')
        ->assertJsonCount(2, 'data');
});

it('só mostra produtos activos, publicados e de lojas activas', function () {
    Product::factory()->create(['name' => 'Visível']);
    Product::factory()->draft()->create(['name' => 'Rascunho']);
    Product::factory()->unpublished()->create(['name' => 'Por publicar']);
    Product::factory()->create(['name' => 'Futuro', 'published_at' => now()->addDay()]);
    Product::factory()->for(Store::factory()->suspended())->create(['name' => 'Loja suspensa']);

    $this->getJson('/api/v1/products')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Visível');
});

it('devolve preços em unidades menores com moeda e só marca preço antigo quando é maior', function () {
    Product::factory()->create(['name' => 'Com promoção', 'price_amount' => 2_850_000, 'compare_at_amount' => 3_500_000]);
    Product::factory()->create(['name' => 'Sem promoção', 'price_amount' => 1_000_000, 'compare_at_amount' => 900_000]);

    $data = collect($this->getJson('/api/v1/products')->json('data'))->keyBy('name');

    expect($data['Com promoção']['price'])->toBe(['amount' => 2_850_000, 'currency' => 'AOA'])
        ->and($data['Com promoção']['old_price'])->toBe(['amount' => 3_500_000, 'currency' => 'AOA'])
        ->and($data['Sem promoção']['old_price'])->toBeNull();
});

it('filtra por categoria usando o nome ou o slug', function () {
    $acessorios = Category::factory()->create(['name' => 'Acessórios', 'slug' => 'acessorios']);
    Product::factory()->for($acessorios)->create(['name' => 'Mala']);
    Product::factory()->create(['name' => 'Outro']);

    expect(names($this->getJson('/api/v1/products?category=Acessórios')))->toBe(['Mala'])
        ->and(names($this->getJson('/api/v1/products?category=acessorios')))->toBe(['Mala'])
        ->and($this->getJson('/api/v1/products?category=')->json('meta.total'))->toBe(2);
});

it('pesquisa por nome, categoria ou loja', function () {
    $tech = Category::factory()->create(['name' => 'Tecnologia', 'slug' => 'tecnologia']);
    $store = Store::factory()->create(['name' => 'Ponto Digital']);
    Product::factory()->create(['name' => 'Ténis Runner']);
    Product::factory()->for($tech)->for($store)->create(['name' => 'Relógio']);

    expect(names($this->getJson('/api/v1/products?q=runner')))->toBe(['Ténis Runner'])
        ->and(names($this->getJson('/api/v1/products?q=tecnologia')))->toBe(['Relógio'])
        ->and(names($this->getJson('/api/v1/products?q=ponto')))->toBe(['Relógio'])
        ->and($this->getJson('/api/v1/products?q=nada-disto')->json('meta.total'))->toBe(0);
});

it('filtra por preço, promoção, avaliação e destaque', function () {
    Product::factory()->create(['name' => 'Barato', 'price_amount' => 1_000_000, 'rating_avg' => 4.2]);
    Product::factory()->create(['name' => 'Caro promo', 'price_amount' => 5_000_000, 'compare_at_amount' => 6_000_000, 'rating_avg' => 4.9, 'is_featured' => true]);

    expect(names($this->getJson('/api/v1/products?price_min=2000000')))->toBe(['Caro promo'])
        ->and(names($this->getJson('/api/v1/products?price_max=2000000')))->toBe(['Barato'])
        ->and(names($this->getJson('/api/v1/products?on_sale=1')))->toBe(['Caro promo'])
        ->and(names($this->getJson('/api/v1/products?rating_min=4.7')))->toBe(['Caro promo'])
        ->and(names($this->getJson('/api/v1/products?featured=1')))->toBe(['Caro promo']);
});

it('ordena por preço, popularidade, avaliação e data', function () {
    Product::factory()->create(['name' => 'A', 'price_amount' => 300, 'sold_count' => 1, 'rating_avg' => 4.0, 'published_at' => now()->subDays(3)]);
    Product::factory()->create(['name' => 'B', 'price_amount' => 100, 'sold_count' => 9, 'rating_avg' => 4.9, 'published_at' => now()->subDays(1)]);
    Product::factory()->create(['name' => 'C', 'price_amount' => 200, 'sold_count' => 5, 'rating_avg' => 4.5, 'published_at' => now()->subDays(2)]);

    expect(names($this->getJson('/api/v1/products?sort=price_asc')))->toBe(['B', 'C', 'A'])
        ->and(names($this->getJson('/api/v1/products?sort=price_desc')))->toBe(['A', 'C', 'B'])
        ->and(names($this->getJson('/api/v1/products?sort=popular')))->toBe(['B', 'C', 'A'])
        ->and(names($this->getJson('/api/v1/products?sort=rating')))->toBe(['B', 'C', 'A'])
        ->and(names($this->getJson('/api/v1/products?sort=newest')))->toBe(['B', 'C', 'A']);
});

it('pagina e valida parâmetros', function () {
    Product::factory()->count(5)->create();

    $this->getJson('/api/v1/products?per_page=2&page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.current_page', 2)
        ->assertJsonPath('meta.total', 5)
        ->assertJsonPath('meta.per_page', 2);

    $this->getJson('/api/v1/products?per_page=100')->assertUnprocessable()->assertJsonValidationErrors(['per_page']);
    $this->getJson('/api/v1/products?sort=aleatorio')->assertUnprocessable()->assertJsonValidationErrors(['sort']);
});

it('mostra o detalhe com loja, imagens e variantes', function () {
    Storage::fake('public');
    $product = Product::factory()->create(['slug' => 'tenis-runner', 'name' => 'Ténis Runner']);
    ProductVariant::factory()->for($product)->create(['sku' => 'SKU-A', 'attributes' => ['color' => 'Coral'], 'stock_on_hand' => 10, 'stock_reserved' => 3]);
    ProductVariant::factory()->for($product)->create(['sku' => 'SKU-INACTIVA', 'is_active' => false]);
    Media::query()->create([
        'model_type' => $product->getMorphClass(), 'model_id' => $product->id,
        'path' => 'products/x.jpg', 'mime' => 'image/jpeg', 'size' => 10,
    ]);

    $this->getJson('/api/v1/products/tenis-runner')
        ->assertOk()
        ->assertJsonPath('data.slug', 'tenis-runner')
        ->assertJsonPath('data.store.name', $product->store->name)
        ->assertJsonCount(1, 'data.variants')
        ->assertJsonPath('data.variants.0.sku', 'SKU-A')
        ->assertJsonPath('data.variants.0.attributes.color', 'Coral')
        ->assertJsonPath('data.variants.0.stock', 7)
        ->assertJsonCount(1, 'data.images');

    expect($this->getJson('/api/v1/products/tenis-runner')->json('data.image'))->toContain('products/x.jpg');
});

it('devolve 404 problem+json para produtos inexistentes ou não visíveis', function () {
    Product::factory()->draft()->create(['slug' => 'rascunho']);

    $this->getJson('/api/v1/products/nao-existe')->assertNotFound()->assertJsonPath('status', 404);
    $this->getJson('/api/v1/products/rascunho')->assertNotFound();
});

it('sugere produtos relacionados da mesma categoria sem repetir o próprio', function () {
    $category = Category::factory()->create();
    $main = Product::factory()->for($category)->create(['slug' => 'principal', 'name' => 'Principal']);
    Product::factory()->for($category)->create(['name' => 'Irmão', 'sold_count' => 50]);
    Product::factory()->for($category)->draft()->create(['name' => 'Rascunho']);
    Product::factory()->create(['name' => 'Outra categoria']);

    $response = $this->getJson('/api/v1/products/'.$main->slug.'/related');

    expect(names($response))->toBe(['Irmão']);
});

it('recalcula preço, preço antigo e stock a partir das variantes activas', function () {
    $product = Product::factory()->create(['price_amount' => 0, 'stock_total' => 0]);
    ProductVariant::factory()->for($product)->create(['price_amount' => 500, 'compare_at_amount' => 700, 'stock_on_hand' => 5, 'stock_reserved' => 2]);
    ProductVariant::factory()->for($product)->create(['price_amount' => 900, 'stock_on_hand' => 4]);
    ProductVariant::factory()->for($product)->create(['price_amount' => 100, 'stock_on_hand' => 99, 'is_active' => false]);

    app(RecalculateProductSummary::class)->handle($product);

    $product->refresh();
    expect($product->price_amount)->toBe(500)
        ->and($product->compare_at_amount)->toBe(700)
        ->and($product->stock_total)->toBe(7);
});
