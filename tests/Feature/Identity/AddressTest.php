<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Identity\Models\Address;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\CreatesOrders;

uses(RefreshDatabase::class);

function addressPayload(array $overrides = []): array
{
    return CreatesOrders::address($overrides);
}

it('lista as províncias de Angola', function () {
    CreatesOrders::province('luanda', 'Luanda');
    CreatesOrders::province('benguela', 'Benguela');

    $this->getJson('/api/v1/geo/provinces')
        ->assertOk()
        ->assertJsonPath('data.0.slug', 'benguela')
        ->assertJsonPath('data.1.name', 'Luanda');
});

it('exige autenticação nas moradas', function () {
    $this->getJson('/api/v1/me/addresses')->assertUnauthorized();
    $this->postJson('/api/v1/me/addresses', [])->assertUnauthorized();
});

it('cria moradas: a primeira fica preferida e normaliza o telefone', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/me/addresses', addressPayload(['label' => 'Casa']))
        ->assertCreated()
        ->assertJsonPath('data.is_default', true)
        ->assertJsonPath('data.phone', '+244923456789')
        ->assertJsonPath('data.province.name', 'Luanda');

    $this->postJson('/api/v1/me/addresses', addressPayload(['label' => 'Trabalho']))
        ->assertCreated()
        ->assertJsonPath('data.is_default', false);
});

it('marcar outra morada como preferida desmarca a anterior', function () {
    Sanctum::actingAs($user = User::factory()->create());
    $first = $this->postJson('/api/v1/me/addresses', addressPayload())->json('data.id');
    $second = $this->postJson('/api/v1/me/addresses', addressPayload(['street' => 'Outra rua']))->json('data.id');

    $this->putJson("/api/v1/me/addresses/{$second}/default")->assertOk()->assertJsonPath('data.is_default', true);

    expect(Address::query()->where('user_id', $user->id)->where('is_default', true)->count())->toBe(1)
        ->and(Address::query()->where('public_id', $first)->value('is_default'))->toBeFalsy();

    $this->getJson('/api/v1/me/addresses')->assertJsonPath('data.0.id', $second);
});

it('ao apagar a morada preferida, outra passa a sê-lo', function () {
    Sanctum::actingAs(User::factory()->create());
    $first = $this->postJson('/api/v1/me/addresses', addressPayload())->json('data.id');
    $second = $this->postJson('/api/v1/me/addresses', addressPayload(['street' => 'Outra rua']))->json('data.id');

    $this->deleteJson("/api/v1/me/addresses/{$first}")->assertNoContent();

    $this->getJson('/api/v1/me/addresses')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $second)
        ->assertJsonPath('data.0.is_default', true);
});

it('actualiza uma morada própria e não deixa mexer nas de outros', function () {
    Sanctum::actingAs(User::factory()->create());
    $id = $this->postJson('/api/v1/me/addresses', addressPayload())->json('data.id');

    $this->putJson("/api/v1/me/addresses/{$id}", addressPayload(['street' => 'Rua nova']))
        ->assertOk()
        ->assertJsonPath('data.street', 'Rua nova');

    Sanctum::actingAs(User::factory()->create());
    $this->putJson("/api/v1/me/addresses/{$id}", addressPayload())->assertNotFound();
    $this->deleteJson("/api/v1/me/addresses/{$id}")->assertNotFound();
    $this->getJson('/api/v1/me/addresses')->assertJsonCount(0, 'data');
});

it('valida a morada', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/me/addresses', addressPayload(['province' => 'atlantida', 'phone' => 'abc', 'street' => '']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['province', 'phone', 'street']);

    $this->postJson('/api/v1/me/addresses', addressPayload(['latitude' => -8.8]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['longitude']);

    $this->postJson('/api/v1/me/addresses', addressPayload(['latitude' => -8.8383, 'longitude' => 13.2344]))
        ->assertCreated()
        ->assertJsonPath('data.latitude', -8.8383);
});
