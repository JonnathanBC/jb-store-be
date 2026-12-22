<?php

namespace App\Modules\Identity;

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
     * migrations, routes, views, events, etc. can be loaded here
     */
    public function boot(): void
    {
        // migrations
        $this->loadMigrationsFrom(__DIR__ . '/database/migrations');

        // routes
        $this->loadRoutesFrom(__DIR__ . '/routes/api.php');
    }
}
