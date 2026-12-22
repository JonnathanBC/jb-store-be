<?php

use Illuminate\Support\Facades\Route;

Route::prefix('api')
    ->middleware('api')
    ->group(function () {
        Route::get('/users', [\App\Modules\Users\Http\Controllers\UserController::class, 'index']);
    });
