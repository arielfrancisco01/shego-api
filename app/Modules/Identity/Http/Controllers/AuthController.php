<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Identity\Actions\LoginUser;
use App\Modules\Identity\Actions\RegisterUser;
use App\Modules\Identity\Http\Requests\LoginRequest;
use App\Modules\Identity\Http\Requests\RegisterRequest;
use App\Modules\Identity\Http\Resources\UserResource;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

final class AuthController extends Controller
{
    public function register(RegisterRequest $request, RegisterUser $registerUser): JsonResponse
    {
        $this->ensureSession($request);

        $user = $registerUser->handle($request->validated());

        $this->webGuard()->login($user);
        $request->session()->regenerate();

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    public function login(LoginRequest $request, LoginUser $loginUser): JsonResponse
    {
        $this->ensureSession($request);

        $user = $loginUser->handle(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            $request->boolean('remember'),
        );

        $request->session()->regenerate();

        return (new UserResource($user))->response();
    }

    public function logout(Request $request): Response
    {
        $this->webGuard()->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    /** O login por cookie só funciona a partir de origens "stateful" (D3). */
    private function ensureSession(Request $request): void
    {
        abort_unless($request->hasSession(), 403, 'Origem não autorizada para autenticação por cookie.');
    }

    private function webGuard(): StatefulGuard
    {
        return Auth::guard('web');
    }
}
