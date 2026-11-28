<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Geo\Actions\ReverseGeocode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Support\CreatesOrders;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    CreatesOrders::province('luanda', 'Luanda');
    CreatesOrders::province('benguela', 'Benguela');
});

// Resposta de EXEMPLO no formato do Nominatim (não é um resultado real).
function geocoderSample(array $address = []): array
{
    return ['address' => array_merge([
        'house_number' => '12',
        'road' => 'Rua 5',
        'suburb' => 'Kikolo',
        'county' => 'Município de Cacuaco',
        'state' => 'Província de Luanda',
        'country' => 'Angola',
    ], $address)];
}

it('exige autenticação e coordenadas válidas', function () {
    $this->getJson('/api/v1/geo/reverse?lat=-8.8&lng=13.2')->assertUnauthorized();

    Sanctum::actingAs(User::factory()->create());
    $this->getJson('/api/v1/geo/reverse')->assertUnprocessable()->assertJsonValidationErrors(['lat', 'lng']);
    $this->getJson('/api/v1/geo/reverse?lat=200&lng=13.2')->assertUnprocessable()->assertJsonValidationErrors(['lat']);
});

it('converte coordenadas em província, município, bairro e rua', function () {
    Http::fake(['*' => Http::response(geocoderSample())]);
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/geo/reverse?lat=-8.8383&lng=13.2344')
        ->assertOk()
        ->assertJsonPath('data.province.slug', 'luanda')
        ->assertJsonPath('data.province.name', 'Luanda')
        ->assertJsonPath('data.municipality', 'Cacuaco')
        ->assertJsonPath('data.neighbourhood', 'Kikolo')
        ->assertJsonPath('data.street', 'Rua 5, 12');

    Http::assertSent(fn ($request) => $request->hasHeader('User-Agent') && $request['format'] === 'jsonv2');
});

it('deixa a null o que não consegue identificar', function () {
    Http::fake(['*' => Http::response(['address' => ['state' => 'Benguela', 'city' => 'Benguela']])]);
    Sanctum::actingAs(User::factory()->create());

    $response = $this->getJson('/api/v1/geo/reverse?lat=-12.5&lng=13.4')->assertOk();

    expect($response->json('data.province.slug'))->toBe('benguela')
        // o município igual à província não ajuda
        ->and($response->json('data.municipality'))->toBeNull()
        ->and($response->json('data.street'))->toBeNull()
        ->and($response->json('data.neighbourhood'))->toBeNull();
});

it('devolve província nula quando não existe na lista', function () {
    Http::fake(['*' => Http::response(['address' => ['state' => 'Atlântida', 'road' => 'Rua X']])]);
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/geo/reverse?lat=-8.8&lng=13.2')
        ->assertOk()
        ->assertJsonPath('data.province', null)
        ->assertJsonPath('data.street', 'Rua X');
});

it('responde 503 se o serviço externo falhar', function () {
    Http::fake(['*' => Http::response('erro', 500)]);
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/geo/reverse?lat=-8.8&lng=13.2')->assertStatus(503)->assertJsonPath('status', 503);
});

it('guarda o resultado em cache para as mesmas coordenadas', function () {
    Http::fake(['*' => Http::response(geocoderSample())]);
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/geo/reverse?lat=-8.83831&lng=13.23441')->assertOk();
    $this->getJson('/api/v1/geo/reverse?lat=-8.83832&lng=13.23442')->assertOk();

    Http::assertSentCount(1);
});

it('reconhece variações do nome da província', function (string $state) {
    expect(ReverseGeocode::map(['state' => $state])['province']['slug'] ?? null)->toBe('luanda');
})->with(['Luanda', 'Província de Luanda', 'Luanda Province', 'LUANDA']);
