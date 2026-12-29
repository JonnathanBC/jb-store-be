<?php

use App\Modules\Catalog\Http\Controllers\App\CategoryController;
use App\Modules\Catalog\Http\Controllers\App\ProductController;

use Illuminate\Support\Facades\Route;

Route::prefix('products')
    ->name('products.')
    ->group(function () {
        Route::get('/', [ProductController::class, 'index']);
        Route::get('/{product}', [ProductController::class, 'show']);
    });

Route::prefix('categories')
    ->name('categories.')
    ->group(function (): void {
        Route::get('/', [CategoryController::class, 'index'])->name('index');
        Route::get('/{category}', [CategoryController::class, 'show'])->name('show');
    });
