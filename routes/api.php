<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AuthFlowController;
use App\Http\Controllers\Api\SessionController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| GAS Public API (v2)
|--------------------------------------------------------------------------
| Stateless, intent-driven authentication orchestration endpoints. All routes
| are JSON and expect an X-Client-ID header plus a device fingerprint payload.
*/
Route::prefix('auth/v2')->group(function (): void {
    Route::post('/initiate', [AuthFlowController::class, 'initiate'])
        ->middleware('throttle:gas-initiate')
        ->name('gas.initiate');

    Route::post('/continue', [AuthFlowController::class, 'continue'])
        ->middleware('throttle:gas-continue')
        ->name('gas.continue');

    Route::middleware('auth:api')->group(function (): void {
        Route::get('/session', [SessionController::class, 'show'])->name('gas.session');
        Route::post('/logout', [SessionController::class, 'logout'])->name('gas.logout');
    });
});

Route::get('/user', static function (Request $request) {
    return $request->user();
})->middleware('auth:api');
