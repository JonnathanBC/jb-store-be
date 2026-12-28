<?php

namespace App\Modules\Identity;

use App\Modules\Identity\Enums\UserRole;
use App\Modules\Identity\Models\User;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;
use Illuminate\Auth\Notifications\VerifyEmail;


class IdentityServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     * can register services, bindings, singletons, etc. here
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap services.
     * migrations, routes, views, events, gates, etc. can be loaded here
     */
    public function boot(): void
    {
        // migrations
        $this->loadMigrationsFrom(__DIR__ . '/Database/migrations');

        // routes
        Route::middleware('api')
            ->prefix('api/v1')
            ->group(__DIR__ . '/routes/api.php');

        // Gate
        Gate::define(
            'access-admin',
            static fn (?User $user): bool => $user !== null && $user->role === UserRole::Admin,
        );

        // throttling
        RateLimiter::for('register', fn (Request $request) => $this->authLimits($request, 'register'));
        RateLimiter::for('login', fn (Request $request) => $this->authLimits($request, 'login'));
        RateLimiter::for('password', fn (Request $request) => $this->authLimits($request, 'password'));

        ResetPassword::createUrlUsing(function (object $notifiable, string $token): string {
            $frontendUrl = rtrim((string) config('app.frontend_url', 'http://localhost:3000'), '/');
            $email = urlencode((string) $notifiable->getEmailForPasswordReset());

            return "{$frontendUrl}/reset-password?token={$token}&email={$email}";
        });

        // TODO: revisar al implementar la ruta ( verify email )
        VerifyEmail::createUrlUsing(function (object $notifiable): string {
            return URL::temporarySignedRoute(
                'identity.auth.verify-email',
                Carbon::now()->addMinutes((int) config('auth.verification.expire', 60)),
                [
                    'id' => $notifiable->getKey(),
                    'hash' => sha1((string) $notifiable->getEmailForVerification()),
                ],
            );
        });

        RateLimiter::for('verification', function (Request $request): Limit {
            $key = $request->user()?->getAuthIdentifier()
                ? 'user:'.$request->user()->getAuthIdentifier()
                : 'ip:'.$request->ip();

            return Limit::perMinute(6)
                ->by($key)
                ->response(function (Request $request, array $headers) {
                    return response()->json([
                        'message' => 'Too Many Attempts.',
                        'retry_after' => (int) ($headers['Retry-After'] ?? 60),
                    ], 429, $headers);
                });
        });
    }

    private function authLimits(Request $request, string $name): array
    {
        $email = mb_strtolower(trim((string) $request->input('email', '')));

        return [
            Limit::perMinute(5)->by("{$name}-email:{$email}|{$request->ip()}"),
            Limit::perMinute(20)->by("{$name}-ip:{$request->ip()}"),
        ];
    }
}
