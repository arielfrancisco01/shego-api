<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

final class ShegoServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Password::defaults(fn (): Password => Password::min(8)->letters()->numbers());

        $this->configureRateLimiting();
        $this->configureNotificationUrls();
        $this->mapModuleRoutes();
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(120)
            ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(5)
            ->by(Str::lower((string) $request->input('email')).'|'.$request->ip()));

        RateLimiter::for('register', fn (Request $request): Limit => Limit::perHour(10)
            ->by((string) $request->ip()));
    }

    private function configureNotificationUrls(): void
    {
        ResetPassword::createUrlUsing(function (object $user, string $token): string {
            $email = method_exists($user, 'getEmailForPasswordReset') ? $user->getEmailForPasswordReset() : '';

            return rtrim((string) config('shego.frontend_url'), '/')
                .'/reset-password?token='.$token.'&email='.urlencode((string) $email);
        });
    }

    /** Carrega app/Modules/<Modulo>/routes.php em /api/v1. */
    private function mapModuleRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        foreach (glob(app_path('Modules/*/routes.php')) ?: [] as $file) {
            Route::middleware(['api', 'throttle:api'])
                ->prefix('api/v1')
                ->group($file);
        }
    }
}
