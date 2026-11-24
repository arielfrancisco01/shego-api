<?php

declare(strict_types=1);

use App\Modules\Catalog\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('devolve só os produtos pedidos por slug (e só os visíveis)', function () {
    Product::factory()->create(['slug' => 'a', 'name' => 'A']);
    Product::factory()->create(['slug' => 'b', 'name' => 'B']);
    Product::factory()->create(['slug' => 'c', 'name' => 'C']);
    Product::factory()->draft()->create(['slug' => 'rascunho', 'name' => 'R']);

    $names = collect($this->getJson('/api/v1/products?slugs=a,c,rascunho,nao-existe')->assertOk()->json('data'))
        ->pluck('name')->sort()->values()->all();

    expect($names)->toBe(['A', 'C']);
});

it('limita o número de slugs por pedido', function () {
    $slugs = implode(',', array_map(fn (int $i): string => "s{$i}", range(1, 49)));

    $this->getJson('/api/v1/products?slugs='.$slugs)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slugs']);
});
