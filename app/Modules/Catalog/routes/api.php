<?php

use App\Modules\Catalog\Http\Controllers\Api\ProductController;
use Illuminate\Support\Facades\Route;

Route::prefix('api/products')
    ->middleware('api')
    ->group(function () {
        Route::get('/', [ProductController::class, 'index']);
        Route::get('/{product}', [ProductController::class, 'show']);
    });
