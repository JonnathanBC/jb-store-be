<?php

namespace App\Modules\Identity;

use App\Modules\Identity\Enums\UserRole;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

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
            ->prefix('api')
            ->group(__DIR__ . '/routes/api.php');

        // Gate
        Gate::define(
            'access-admin',
            static fn (?User $user): bool => $user !== null && $user->role === UserRole::Admin,
        );
    }
}
