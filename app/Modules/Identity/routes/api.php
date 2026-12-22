<?php

use Illuminate\Support\Facades\Route;

Route::prefix('api')
    ->middleware('api')
    ->group(function () {
        Route::get('/users', [\App\Modules\Identity\Http\Controllers\UserController::class, 'index']);
    });
