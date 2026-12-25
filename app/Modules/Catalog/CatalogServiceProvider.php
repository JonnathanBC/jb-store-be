<?php

namespace App\Modules\Catalog;

use Illuminate\Support\Facades\Route;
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
        $this->loadMigrationsFrom(__DIR__ . '/Database/migrations');

        // routes
        $this->loadRoutesFrom(__DIR__ . '/routes/api.php');

        // routes
        Route::middleware('api')
            ->prefix('api/v1')
            ->group(__DIR__ . '/routes/api.php');
    }
}
