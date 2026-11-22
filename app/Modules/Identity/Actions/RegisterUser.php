<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Models\User;
use Illuminate\Auth\Events\Registered;

final class RegisterUser
{
    /**
     * @param  array<string, mixed>  $data  name, email, password e (opcional) phone, já validados
     */
    public function handle(array $data): User
    {
        $user = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
        ]);

        event(new Registered($user));

        return $user;
    }
}
