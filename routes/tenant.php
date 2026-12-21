<?php

use App\Http\Controllers\Tenant\CashSessionController;
use App\Http\Controllers\Tenant\CategoryController;
use App\Http\Controllers\Tenant\InventoryController;
use App\Http\Controllers\Tenant\LocationController;
use App\Http\Controllers\Tenant\PosDeviceController;
use App\Http\Controllers\Tenant\ProductController;
use App\Http\Controllers\Tenant\ProductImportController;
use App\Http\Controllers\Tenant\PurchaseController;
use App\Http\Controllers\Tenant\SaleController;
use App\Http\Controllers\Tenant\SupplierController;
use App\Http\Controllers\Tenant\SupplierDocumentController;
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

        Route::get('products/import', [ProductImportController::class, 'index'])->name('products.import.index');
        Route::get('products/import/template', [ProductImportController::class, 'template'])->name('products.import.template');
        Route::post('products/import', [ProductImportController::class, 'store'])->name('products.import.store');
        Route::get('products/import/{file}', [ProductImportController::class, 'preview'])
            ->where('file', '[A-Za-z0-9\-]+\.csv')
            ->name('products.import.preview');
        Route::post('products/import/{file}/confirm', [ProductImportController::class, 'confirm'])
            ->where('file', '[A-Za-z0-9\-]+\.csv')
            ->name('products.import.confirm');

        Route::resource('products', ProductController::class)->except(['show']);
        Route::resource('categories', CategoryController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('taxes', TaxController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('suppliers', SupplierController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('purchases', PurchaseController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
        Route::post('purchases/{purchase}/receive', [PurchaseController::class, 'receive'])->name('purchases.receive');
        Route::post('purchases/{purchase}/cancel', [PurchaseController::class, 'cancel'])->name('purchases.cancel');

        Route::get('pos-devices', [PosDeviceController::class, 'index'])->name('pos-devices.index');
        Route::post('pos-devices', [PosDeviceController::class, 'store'])->name('pos-devices.store');
        Route::post('pos-devices/{posDevice}/pairing-code', [PosDeviceController::class, 'refreshPairing'])->name('pos-devices.pairing-code');
        Route::post('pos-devices/{posDevice}/revoke', [PosDeviceController::class, 'revoke'])->name('pos-devices.revoke');

        Route::get('supplier-documents', [SupplierDocumentController::class, 'index'])->name('supplier-documents.index');
        Route::get('supplier-documents/create', [SupplierDocumentController::class, 'create'])->name('supplier-documents.create');
        Route::post('supplier-documents', [SupplierDocumentController::class, 'store'])->name('supplier-documents.store');
        Route::post('supplier-documents/qr', [SupplierDocumentController::class, 'decodeQr'])->name('supplier-documents.qr');
        Route::get('supplier-documents/{supplierDocument}', [SupplierDocumentController::class, 'show'])->name('supplier-documents.show');
        Route::get('supplier-documents/{supplierDocument}/file', [SupplierDocumentController::class, 'file'])->name('supplier-documents.file');
        Route::get('supplier-documents/{supplierDocument}/preview', [SupplierDocumentController::class, 'preview'])->name('supplier-documents.preview');
        Route::post('supplier-documents/{supplierDocument}/confirm', [SupplierDocumentController::class, 'confirm'])->name('supplier-documents.confirm');
        Route::post('supplier-documents/{supplierDocument}/products', [SupplierDocumentController::class, 'storeProduct'])->name('supplier-documents.products.store');

        Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
        Route::get('sales/{sale}', [SaleController::class, 'show'])->name('sales.show');
        Route::post('sales/{sale}/review', [SaleController::class, 'review'])->name('sales.review');

        Route::get('cash-sessions', [CashSessionController::class, 'index'])->name('cash-sessions.index');
        Route::get('cash-sessions/{cashSession}', [CashSessionController::class, 'show'])->name('cash-sessions.show');

        Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
        Route::post('inventory/adjustments', [InventoryController::class, 'adjust'])->name('inventory.adjust');
        Route::post('inventory/transfers', [InventoryController::class, 'transfer'])->name('inventory.transfer');
        Route::get('inventory/movements', [InventoryController::class, 'movements'])->name('inventory.movements');
    });
