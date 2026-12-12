<?php

use App\Http\Controllers\Tenant\CategoryController;
use App\Http\Controllers\Tenant\InventoryController;
use App\Http\Controllers\Tenant\LocationController;
use App\Http\Controllers\Tenant\ProductController;
use App\Http\Controllers\Tenant\PurchaseController;
use App\Http\Controllers\Tenant\SupplierController;
use App\Http\Controllers\Tenant\TaxController;
use App\Http\Controllers\Tenant\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'tenant.required', 'tenant.member'])
    ->prefix('app')
    ->name('tenant.')
    ->group(function () {
        Route::get('/', [WorkspaceController::class, 'dashboard'])->name('dashboard');

        Route::get('locations', [LocationController::class, 'index'])->name('locations.index');
        Route::post('branches', [LocationController::class, 'storeBranch'])->name('branches.store');
        Route::put('branches/{branch}', [LocationController::class, 'updateBranch'])->name('branches.update');
        Route::post('warehouses', [LocationController::class, 'storeWarehouse'])->name('warehouses.store');
        Route::put('warehouses/{warehouse}', [LocationController::class, 'updateWarehouse'])->name('warehouses.update');

        Route::resource('products', ProductController::class)->except(['show']);
        Route::resource('categories', CategoryController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('taxes', TaxController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('suppliers', SupplierController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('purchases', PurchaseController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
        Route::post('purchases/{purchase}/receive', [PurchaseController::class, 'receive'])->name('purchases.receive');
        Route::post('purchases/{purchase}/cancel', [PurchaseController::class, 'cancel'])->name('purchases.cancel');

        Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::post('inventory/adjustments', [InventoryController::class, 'adjust'])->name('inventory.adjust');
        Route::post('inventory/transfers', [InventoryController::class, 'transfer'])->name('inventory.transfer');
        Route::get('inventory/movements', [InventoryController::class, 'movements'])->name('inventory.movements');
    });
