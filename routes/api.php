<?php

use App\Http\Controllers\Api\Pos\PosAuthController;
use App\Http\Controllers\Api\Pos\SyncController;
use Illuminate\Support\Facades\Route;

Route::prefix('pos')->group(function (): void {
    Route::post('pair', [PosAuthController::class, 'pair'])
        ->middleware(['tenant.required', 'throttle:10,1'])
        ->name('api.pos.pair');

    Route::get('me', [PosAuthController::class, 'me'])
        ->middleware(['tenant.required', 'pos.device'])
        ->name('api.pos.me');

    Route::get('sync/pull', [SyncController::class, 'pull'])
        ->middleware(['tenant.required', 'pos.device'])
        ->name('api.pos.sync.pull');
});
