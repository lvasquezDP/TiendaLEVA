<?php

use App\Http\Controllers\Api\Pos\NumberingController;
use App\Http\Controllers\Api\Pos\PosAuthController;
use App\Http\Controllers\Api\Pos\ProductImageController;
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

    Route::get('products/{product}/image', [ProductImageController::class, 'show'])
        ->middleware(['tenant.required', 'pos.device'])
        ->name('api.pos.products.image');

    Route::post('sync/push', [SyncController::class, 'push'])
        ->middleware(['tenant.required', 'pos.device'])
        ->name('api.pos.sync.push');

    Route::post('sync/cash-sessions', [SyncController::class, 'pushCashSessions'])
        ->middleware(['tenant.required', 'pos.device'])
        ->name('api.pos.sync.cash-sessions');

    Route::post('sync/cash-movements', [SyncController::class, 'pushCashMovements'])
        ->middleware(['tenant.required', 'pos.device'])
        ->name('api.pos.sync.cash-movements');

    Route::post('sync/returns', [SyncController::class, 'pushReturns'])
        ->middleware(['tenant.required', 'pos.device'])
        ->name('api.pos.sync.returns');

    Route::post('sync/numbering/claim', [NumberingController::class, 'claim'])
        ->middleware(['tenant.required', 'pos.device'])
        ->name('api.pos.sync.numbering.claim');
});
