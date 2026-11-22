<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

final class EmailVerificationController extends Controller
{
    /** Link assinado enviado por e-mail; termina redireccionando para o frontend. */
    public function verify(string $id, string $hash): RedirectResponse
    {
        $user = User::query()->find($id);

        if ($user === null || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return $this->toFrontend('invalid');
        }

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return $this->toFrontend('verified');
    }

    public function resend(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'O e-mail já está verificado.']);
        }

        $user->sendEmailVerificationNotification();

        return response()->json(['message' => 'Enviámos um novo e-mail de verificação.'], 202);
    }

    private function toFrontend(string $status): RedirectResponse
    {
        return redirect()->away(
            rtrim((string) config('shego.frontend_url'), '/').'/email-verification?status='.$status
        );
    }
}
