<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Models\User;
use App\Modules\Identity\Enums\UserStatus;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class LoginUser
{
    public function handle(string $email, string $password, bool $remember): User
    {
        if (! Auth::attempt(['email' => $email, 'password' => $password], $remember)) {
            throw ValidationException::withMessages([
                'email' => ['Credenciais inválidas.'],
            ]);
        }

        $user = Auth::user();

        if (! $user instanceof User) {
            throw ValidationException::withMessages(['email' => ['Credenciais inválidas.']]);
        }

        if ($user->status === UserStatus::Blocked) {
            Auth::logout();

            throw new AccessDeniedHttpException('Conta bloqueada. Contacta o suporte.');
        }

        $user->forceFill(['last_login_at' => now()])->save();

        return $user;
    }
}
