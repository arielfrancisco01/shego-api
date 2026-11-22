<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    // O login por cookie só funciona a partir de origens "stateful" (D3).
    config(['sanctum.stateful' => ['localhost']]);
    $this->withHeader('Referer', 'http://localhost');
});

function registrationData(array $overrides = []): array
{
    return array_merge([
        'name' => 'Ariel Francisco',
        'email' => 'ariel@example.com',
        'phone' => '923 456 789',
        'password' => 'Segura123',
        'password_confirmation' => 'Segura123',
    ], $overrides);
}

it('regista um utilizador, normaliza o telefone e envia verificação de e-mail', function () {
    Notification::fake();

    $this->postJson('/api/v1/auth/register', registrationData())
        ->assertCreated()
        ->assertJsonPath('data.email', 'ariel@example.com')
        ->assertJsonPath('data.phone', '+244923456789')
        ->assertJsonPath('data.role', 'customer')
        ->assertJsonPath('data.email_verified', false);

    $user = User::query()->where('email', 'ariel@example.com')->firstOrFail();

    expect($user->public_id)->toHaveLength(26);
    Notification::assertSentTo($user, VerifyEmail::class);
});

it('rejeita registo com e-mail repetido, password fraca ou telefone inválido', function () {
    User::factory()->create(['email' => 'ariel@example.com']);

    $this->postJson('/api/v1/auth/register', registrationData())
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    $this->postJson('/api/v1/auth/register', registrationData([
        'email' => 'outro@example.com',
        'password' => 'curta',
        'password_confirmation' => 'curta',
        'phone' => 'abc',
    ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['password', 'phone']);
});

it('faz login com credenciais válidas', function () {
    User::factory()->create(['email' => 'ariel@example.com', 'password' => 'Segura123']);

    $this->postJson('/api/v1/auth/login', ['email' => 'ARIEL@example.com', 'password' => 'Segura123'])
        ->assertOk()
        ->assertJsonPath('data.email', 'ariel@example.com');

    expect(User::query()->firstOrFail()->last_login_at)->not->toBeNull();
});

it('rejeita credenciais inválidas com 422', function () {
    User::factory()->create(['email' => 'ariel@example.com', 'password' => 'Segura123']);

    $this->postJson('/api/v1/auth/login', ['email' => 'ariel@example.com', 'password' => 'errada'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);
});

it('bloqueia o login de contas bloqueadas', function () {
    User::factory()->create([
        'email' => 'ariel@example.com',
        'password' => 'Segura123',
        'status' => 'blocked',
    ]);

    $this->postJson('/api/v1/auth/login', ['email' => 'ariel@example.com', 'password' => 'Segura123'])
        ->assertForbidden();
});

it('recusa login por cookie vindo de origem não autorizada', function () {
    $this->flushHeaders();

    $this->postJson('/api/v1/auth/login', ['email' => 'ariel@example.com', 'password' => 'Segura123'])
        ->assertForbidden();
});

it('limita tentativas de login a 5 por minuto', function () {
    $payload = ['email' => 'ariel@example.com', 'password' => 'errada'];

    foreach (range(1, 5) as $ignored) {
        $this->postJson('/api/v1/auth/login', $payload)->assertUnprocessable();
    }

    $this->postJson('/api/v1/auth/login', $payload)->assertStatus(429);
});

it('exige autenticação em /me e devolve o perfil quando autenticado', function () {
    $this->getJson('/api/v1/me')
        ->assertUnauthorized()
        ->assertJsonPath('status', 401);

    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->public_id)
        ->assertJsonPath('data.email', $user->email);
});

it('actualiza nome e telefone mas nunca role nem status', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->patchJson('/api/v1/me', [
        'name' => 'Novo Nome',
        'phone' => '912345678',
        'role' => 'admin',
        'status' => 'blocked',
    ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Novo Nome')
        ->assertJsonPath('data.phone', '+244912345678')
        ->assertJsonPath('data.role', 'customer');

    expect($user->fresh()->status->value)->toBe('active');

    $this->patchJson('/api/v1/me', ['phone' => 'abc'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['phone']);
});

it('altera a password exigindo a actual', function () {
    $user = User::factory()->create(['password' => 'Segura123']);
    Sanctum::actingAs($user);

    $this->putJson('/api/v1/me/password', [
        'current_password' => 'errada',
        'password' => 'NovaSegura456',
        'password_confirmation' => 'NovaSegura456',
    ])->assertUnprocessable()->assertJsonValidationErrors(['current_password']);

    $this->putJson('/api/v1/me/password', [
        'current_password' => 'Segura123',
        'password' => 'NovaSegura456',
        'password_confirmation' => 'NovaSegura456',
    ])->assertNoContent();

    expect(Hash::check('NovaSegura456', $user->fresh()->password))->toBeTrue();
});

it('termina a sessão no logout', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/auth/logout')->assertNoContent();
});
