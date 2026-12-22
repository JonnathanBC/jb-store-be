<?php

use Illuminate\Support\Facades\Route;

Route::prefix('api')
    ->middleware('api')
    ->group(function () {
        Route::get('/users', [\App\Modules\Identity\Http\Controllers\UserController::class, 'index']);
    });

// Admin
// Route::prefix('api/admin')
//     ->middleware(['api', 'auth:sanctum', 'can:access-admin']) // o tu gate/policy
//     ->group(__DIR__ . '/routes/admin.php');
