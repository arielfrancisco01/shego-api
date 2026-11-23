<?php

declare(strict_types=1);

use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('semeia o catálogo de demonstração de forma idempotente', function () {
    Storage::fake('public');

    $this->seed(CatalogSeeder::class);
    $this->seed(CatalogSeeder::class);

    $response = $this->getJson('/api/v1/products?per_page=48')->assertOk();

    expect($response->json('meta.total'))->toBe(8)
        ->and(collect($response->json('data'))->every(fn ($p) => $p['image'] !== null && $p['stock'] > 0))->toBeTrue();

    $this->getJson('/api/v1/categories')->assertJsonCount(6, 'data');

    $this->getJson('/api/v1/products/tenis-runner')
        ->assertJsonPath('data.price.amount', 2_850_000)
        ->assertJsonPath('data.old_price.amount', 3_500_000)
        ->assertJsonPath('data.variants.0.attributes.color', 'Branco / Coral');

    // "Mais recentes": o último da lista original é o mais recente.
    expect($this->getJson('/api/v1/products?sort=newest&per_page=1')->json('data.0.slug'))->toBe('serum-vitamina-c');
});
