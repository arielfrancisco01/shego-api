<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['sanctum.stateful' => ['localhost']]);
    $this->withHeader('Referer', 'http://localhost');
});

it('envia o link de redefinição e responde igual para e-mails inexistentes', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'ariel@example.com']);

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'ariel@example.com'])->assertOk();
    Notification::assertSentTo($user, ResetPassword::class);

    Notification::fake();
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'ninguem@example.com'])->assertOk();
    Notification::assertNothingSent();
});

it('redefine a password com um token válido e rejeita um inválido', function () {
    $user = User::factory()->create(['password' => 'Antiga123']);
    $token = Password::createToken($user);

    $payload = [
        'email' => $user->email,
        'token' => $token,
        'password' => 'NovaSegura456',
        'password_confirmation' => 'NovaSegura456',
    ];

    $this->postJson('/api/v1/auth/reset-password', array_merge($payload, ['token' => 'invalido']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    $this->postJson('/api/v1/auth/reset-password', $payload)->assertOk();

    expect(Hash::check('NovaSegura456', $user->fresh()->password))->toBeTrue();
});

it('verifica o e-mail através do link assinado e redirecciona para o frontend', function () {
    $user = User::factory()->unverified()->create();

    $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'id' => $user->getKey(),
        'hash' => sha1($user->getEmailForVerification()),
    ]);

    $this->get($url)->assertRedirectContains('status=verified');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('não verifica com hash errado nem com link sem assinatura', function () {
    $user = User::factory()->unverified()->create();

    $bad = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'id' => $user->getKey(),
        'hash' => 'hash-errado',
    ]);

    $this->get($bad)->assertRedirectContains('status=invalid');
    $this->get('/api/v1/auth/email/verify/'.$user->getKey().'/'.sha1($user->email))->assertForbidden();

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});
