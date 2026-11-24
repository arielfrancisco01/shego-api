<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Catalog\Models\Favorite;
use App\Modules\Catalog\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('exige autenticação nos favoritos', function () {
    $this->getJson('/api/v1/me/favorites')->assertUnauthorized();
    $this->putJson('/api/v1/me/favorites/x')->assertUnauthorized();
    $this->deleteJson('/api/v1/me/favorites/x')->assertUnauthorized();
    $this->postJson('/api/v1/me/favorites/merge', ['slugs' => []])->assertUnauthorized();
});

it('guarda um favorito de forma idempotente e lista do mais recente para o mais antigo', function () {
    Sanctum::actingAs(User::factory()->create());
    Product::factory()->create(['slug' => 'um', 'name' => 'Um']);
    Product::factory()->create(['slug' => 'dois', 'name' => 'Dois']);

    $this->putJson('/api/v1/me/favorites/um')->assertNoContent();
    $this->putJson('/api/v1/me/favorites/um')->assertNoContent();
    $this->putJson('/api/v1/me/favorites/dois')->assertNoContent();

    expect(Favorite::query()->count())->toBe(2);

    $this->getJson('/api/v1/me/favorites')
        ->assertOk()
        ->assertJsonPath('data.0.slug', 'dois')
        ->assertJsonPath('data.1.slug', 'um');
});

it('responde 404 ao guardar produtos inexistentes ou não visíveis', function () {
    Sanctum::actingAs(User::factory()->create());
    Product::factory()->draft()->create(['slug' => 'rascunho']);

    $this->putJson('/api/v1/me/favorites/rascunho')->assertNotFound();
    $this->putJson('/api/v1/me/favorites/nao-existe')->assertNotFound();
});

it('remove um favorito e é idempotente', function () {
    Sanctum::actingAs(User::factory()->create());
    Product::factory()->create(['slug' => 'um']);
    $this->putJson('/api/v1/me/favorites/um');

    $this->deleteJson('/api/v1/me/favorites/um')->assertNoContent();
    $this->deleteJson('/api/v1/me/favorites/um')->assertNoContent();
    $this->deleteJson('/api/v1/me/favorites/nao-existe')->assertNoContent();

    expect(Favorite::query()->count())->toBe(0);
});

it('não lista favoritos de produtos que deixaram de estar visíveis', function () {
    Sanctum::actingAs(User::factory()->create());
    $hidden = Product::factory()->create(['slug' => 'escondido']);
    Product::factory()->create(['slug' => 'visivel']);
    $this->putJson('/api/v1/me/favorites/escondido');
    $this->putJson('/api/v1/me/favorites/visivel');

    $hidden->forceFill(['status' => 'inactive'])->save();

    $this->getJson('/api/v1/me/favorites')->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'visivel');
});

it('junta favoritos de visitante, ignorando slugs inválidos, sem duplicar', function () {
    Sanctum::actingAs(User::factory()->create());
    Product::factory()->create(['slug' => 'a']);
    Product::factory()->create(['slug' => 'b']);
    Product::factory()->draft()->create(['slug' => 'rascunho']);
    $this->putJson('/api/v1/me/favorites/a');

    $response = $this->postJson('/api/v1/me/favorites/merge', ['slugs' => ['a', 'b', 'rascunho', 'nao-existe']])
        ->assertOk();

    expect(collect($response->json('data'))->pluck('slug')->sort()->values()->all())->toBe(['a', 'b'])
        ->and(Favorite::query()->count())->toBe(2);

    $this->postJson('/api/v1/me/favorites/merge', ['slugs' => 'a'])->assertUnprocessable();
});

it('mantém os favoritos separados por utilizador', function () {
    Product::factory()->create(['slug' => 'a']);

    Sanctum::actingAs(User::factory()->create());
    $this->putJson('/api/v1/me/favorites/a');

    Sanctum::actingAs(User::factory()->create());
    $this->getJson('/api/v1/me/favorites')->assertJsonCount(0, 'data');
});
