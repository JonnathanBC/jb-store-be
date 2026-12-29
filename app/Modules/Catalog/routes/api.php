<?php

use App\Modules\Catalog\Http\Controllers\App\ProductController;

use Illuminate\Support\Facades\Route;

Route::prefix('products')
    ->group(function () {
        Route::get('/', [ProductController::class, 'index']);
        Route::get('/{product}', [ProductController::class, 'show']);
    });
