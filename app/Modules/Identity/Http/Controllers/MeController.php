<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Models\User;
use App\Modules\Identity\Http\Requests\UpdatePasswordRequest;
use App\Modules\Identity\Http\Requests\UpdateProfileRequest;
use App\Modules\Identity\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

final class MeController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return (new UserResource($this->user($request)))->response();
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $this->user($request);
        $user->fill($request->validated())->save();

        return (new UserResource($user))->response();
    }

    public function password(UpdatePasswordRequest $request): Response
    {
        $this->user($request)
            ->forceFill(['password' => $request->string('password')->toString()])
            ->save();

        return response()->noContent();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
