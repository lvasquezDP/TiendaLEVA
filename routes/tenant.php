<?php

use App\Http\Controllers\Tenant\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'tenant.required', 'tenant.member'])
    ->prefix('app')
    ->name('tenant.')
    ->group(function () {
        Route::get('/', [WorkspaceController::class, 'dashboard'])->name('dashboard');
        Route::get('products', [WorkspaceController::class, 'products'])->name('products.index');
        Route::get('inventory', [WorkspaceController::class, 'inventory'])->name('inventory.index');
        Route::get('suppliers', [WorkspaceController::class, 'suppliers'])->name('suppliers.index');
        Route::get('purchases', [WorkspaceController::class, 'purchases'])->name('purchases.index');
    });
