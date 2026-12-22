<?php

namespace App\Modules\Catalog;

use Illuminate\Support\ServiceProvider;

class CatalogServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // migrations
        $this->loadMigrationsFrom(__DIR__ . '/database/migrations');

        // routes
        $this->loadRoutesFrom(__DIR__ . '/routes/api.php');
    }
}
