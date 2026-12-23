<?php

use App\Modules\Identity\Http\Controllers\AuthController;

use Illuminate\Support\Facades\Route;

Route::prefix('auth')->name('identity.auth.')->group(function (): void {

    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login');
});

// Admin
// Route::prefix('api/admin')
//     ->middleware(['api', 'auth:sanctum', 'can:access-admin']) // o tu gate/policy
//     ->group(__DIR__ . '/routes/admin.php');
