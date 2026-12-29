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
        Route::middleware('api')
            ->prefix('api/v1')
            ->group(__DIR__ . '/routes/api.php');

        // Route::middleware(['api', 'auth:sanctum', ...])
        //     ->prefix('api/v1/admin')
        //     ->group(base_path('app/Modules/Catalog/routes/admin.php'));
    }
}
