<?php

use App\Http\Controllers\Tenant\CashSessionController;
use App\Http\Controllers\Tenant\CategoryController;
use App\Http\Controllers\Tenant\CreditNoteController;
use App\Http\Controllers\Tenant\InitialCatalogController;
use App\Http\Controllers\Tenant\InventoryController;
use App\Http\Controllers\Tenant\LocationController;
use App\Http\Controllers\Tenant\PosDeviceController;
use App\Http\Controllers\Tenant\ProductController;
use App\Http\Controllers\Tenant\ProductImageController;
use App\Http\Controllers\Tenant\ProductImportController;
use App\Http\Controllers\Tenant\PurchaseController;
use App\Http\Controllers\Tenant\PurchasePaymentController;
use App\Http\Controllers\Tenant\ReportController;
use App\Http\Controllers\Tenant\ReportScheduleController;
use App\Http\Controllers\Tenant\SaleController;
use App\Http\Controllers\Tenant\SubscriptionController;
use App\Http\Controllers\Tenant\SupplierController;
use App\Http\Controllers\Tenant\SupplierDocumentController;
use App\Http\Controllers\Tenant\SupportController;
use App\Http\Controllers\Tenant\TaxController;
use App\Http\Controllers\Tenant\TeamController;
use App\Http\Controllers\Tenant\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'tenant.required', 'tenant.member'])
    ->prefix('app')
    ->name('tenant.')
    ->group(function () {
        Route::get('/', [WorkspaceController::class, 'dashboard'])->name('dashboard');
        Route::get('suscripcion', [SubscriptionController::class, 'index'])->name('subscription.index');

        Route::middleware(['tenant.can:locations.manage', 'tenant.feature:locations'])->group(function () {
            Route::get('locations', [LocationController::class, 'index'])->name('locations.index');
            Route::post('branches', [LocationController::class, 'storeBranch'])->name('branches.store');
            Route::put('branches/{branch}', [LocationController::class, 'updateBranch'])->name('branches.update');
            Route::post('warehouses', [LocationController::class, 'storeWarehouse'])->name('warehouses.store');
            Route::put('warehouses/{warehouse}', [LocationController::class, 'updateWarehouse'])->name('warehouses.update');
        });

        Route::middleware('tenant.can:catalog.manage')->group(function () {
            Route::get('products/import', [ProductImportController::class, 'index'])->name('products.import.index');
            Route::get('products/import/template', [ProductImportController::class, 'template'])->name('products.import.template');
            Route::post('products/import', [ProductImportController::class, 'store'])->name('products.import.store');
            Route::get('products/import/{file}', [ProductImportController::class, 'preview'])
                ->where('file', '[A-Za-z0-9\-]+\.csv')
                ->name('products.import.preview');
            Route::post('products/import/{file}/confirm', [ProductImportController::class, 'confirm'])
                ->where('file', '[A-Za-z0-9\-]+\.csv')
                ->name('products.import.confirm');

            Route::get('products/catalog', [InitialCatalogController::class, 'index'])->name('products.catalog.index');
            Route::post('products/catalog', [InitialCatalogController::class, 'import'])->name('products.catalog.import');
            Route::get('products/catalog/price-capture', [InitialCatalogController::class, 'priceCapture'])
                ->name('products.catalog.price-capture');
            Route::post('products/catalog/price-capture', [InitialCatalogController::class, 'savePrices'])
                ->name('products.catalog.price-capture.save');
            Route::get('products/catalog/items/{seedItem}/image', [InitialCatalogController::class, 'image'])
                ->name('products.catalog.image');
        });

        Route::get('products', [ProductController::class, 'index'])
            ->middleware('tenant.can:catalog.view')
            ->name('products.index');
        Route::get('products/{product}/image', [ProductImageController::class, 'show'])
            ->middleware('tenant.can:catalog.view')
            ->name('products.image');
        Route::middleware('tenant.can:catalog.manage')->group(function () {
            Route::get('products/create', [ProductController::class, 'create'])->name('products.create');
            Route::post('products', [ProductController::class, 'store'])->name('products.store');
            Route::get('products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
            Route::put('products/{product}', [ProductController::class, 'update'])->name('products.update');
            Route::delete('products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
        });

        Route::get('categories', [CategoryController::class, 'index'])
            ->middleware('tenant.can:catalog.view')
            ->name('categories.index');
        Route::middleware('tenant.can:catalog.manage')->group(function () {
            Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
            Route::put('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
            Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');
        });

        Route::get('taxes', [TaxController::class, 'index'])
            ->middleware('tenant.can:catalog.view')
            ->name('taxes.index');
        Route::middleware('tenant.can:catalog.manage')->group(function () {
            Route::post('taxes', [TaxController::class, 'store'])->name('taxes.store');
            Route::put('taxes/{tax}', [TaxController::class, 'update'])->name('taxes.update');
            Route::delete('taxes/{tax}', [TaxController::class, 'destroy'])->name('taxes.destroy');
        });

        Route::get('suppliers', [SupplierController::class, 'index'])
            ->middleware('tenant.can:purchasing.view')
            ->name('suppliers.index');
        Route::middleware('tenant.can:purchasing.manage')->group(function () {
            Route::post('suppliers', [SupplierController::class, 'store'])->name('suppliers.store');
            Route::put('suppliers/{supplier}', [SupplierController::class, 'update'])->name('suppliers.update');
            Route::delete('suppliers/{supplier}', [SupplierController::class, 'destroy'])->name('suppliers.destroy');
        });

        Route::get('purchases', [PurchaseController::class, 'index'])
            ->middleware('tenant.can:purchasing.view')
            ->name('purchases.index');
        Route::middleware('tenant.can:purchasing.manage')->group(function () {
            Route::get('purchases/create', [PurchaseController::class, 'create'])->name('purchases.create');
            Route::post('purchases', [PurchaseController::class, 'store'])->name('purchases.store');
        });
        Route::get('purchases/{purchase}', [PurchaseController::class, 'show'])
            ->middleware('tenant.can:purchasing.view')
            ->name('purchases.show');
        Route::middleware('tenant.can:purchasing.manage')->group(function () {
            Route::get('purchases/{purchase}/edit', [PurchaseController::class, 'edit'])->name('purchases.edit');
            Route::put('purchases/{purchase}', [PurchaseController::class, 'update'])->name('purchases.update');
            Route::post('purchases/{purchase}/receive', [PurchaseController::class, 'receive'])->name('purchases.receive');
            Route::post('purchases/{purchase}/cancel', [PurchaseController::class, 'cancel'])->name('purchases.cancel');
            Route::post('purchases/{purchase}/payments', [PurchasePaymentController::class, 'store'])->name('purchases.payments.store');
        });

        Route::middleware('tenant.can:pos-devices.manage')->group(function () {
            Route::get('pos-devices', [PosDeviceController::class, 'index'])->name('pos-devices.index');
            Route::post('pos-devices', [PosDeviceController::class, 'store'])->name('pos-devices.store');
            Route::post('pos-devices/{posDevice}/pairing-code', [PosDeviceController::class, 'refreshPairing'])->name('pos-devices.pairing-code');
            Route::post('pos-devices/{posDevice}/revoke', [PosDeviceController::class, 'revoke'])->name('pos-devices.revoke');
        });

        Route::middleware('tenant.can:purchasing.manage')->group(function () {
            Route::middleware('tenant.feature:supplier_documents')->group(function () {
                Route::get('supplier-documents/create', [SupplierDocumentController::class, 'create'])->name('supplier-documents.create');
                Route::post('supplier-documents', [SupplierDocumentController::class, 'store'])->name('supplier-documents.store');
                Route::post('supplier-documents/qr', [SupplierDocumentController::class, 'decodeQr'])->name('supplier-documents.qr');
                Route::post('supplier-documents/{supplierDocument}/confirm', [SupplierDocumentController::class, 'confirm'])->name('supplier-documents.confirm');
                Route::post('supplier-documents/{supplierDocument}/products', [SupplierDocumentController::class, 'storeProduct'])->name('supplier-documents.products.store');
            });
        });
        Route::middleware(['tenant.can:purchasing.view', 'tenant.feature:supplier_documents'])->group(function () {
            Route::get('supplier-documents', [SupplierDocumentController::class, 'index'])->name('supplier-documents.index');
            Route::get('supplier-documents/{supplierDocument}', [SupplierDocumentController::class, 'show'])->name('supplier-documents.show');
            Route::get('supplier-documents/{supplierDocument}/file', [SupplierDocumentController::class, 'file'])->name('supplier-documents.file');
            Route::get('supplier-documents/{supplierDocument}/preview', [SupplierDocumentController::class, 'preview'])->name('supplier-documents.preview');
        });

        Route::middleware('tenant.can:sales.view')->group(function () {
            Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
            Route::get('sales/{sale}', [SaleController::class, 'show'])->name('sales.show');
        });
        Route::post('sales/{sale}/review', [SaleController::class, 'review'])
            ->middleware('tenant.can:sales.review')
            ->name('sales.review');
        Route::post('sales/{sale}/returns', [CreditNoteController::class, 'store'])
            ->middleware('tenant.can:returns.manage')
            ->name('sales.returns.store');

        Route::middleware('tenant.can:returns.view')->group(function () {
            Route::get('credit-notes', [CreditNoteController::class, 'index'])->name('credit-notes.index');
            Route::get('credit-notes/{creditNote}', [CreditNoteController::class, 'show'])->name('credit-notes.show');
        });

        Route::middleware('tenant.can:cash-sessions.view')->group(function () {
            Route::get('cash-sessions', [CashSessionController::class, 'index'])->name('cash-sessions.index');
            Route::get('cash-sessions/{cashSession}', [CashSessionController::class, 'show'])->name('cash-sessions.show');
        });

        Route::middleware('tenant.can:reports.view')->group(function () {
            Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
            Route::get('reports/export/{section}/{format?}', [ReportController::class, 'export'])
                ->middleware('tenant.feature:advanced_reports')
                ->name('reports.export');
        });
        Route::middleware(['tenant.can:reports.view', 'tenant.feature:scheduled_reports'])->group(function () {
            Route::get('reports/schedule', [ReportScheduleController::class, 'index'])->name('reports.schedule.index');
            Route::post('reports/schedule', [ReportScheduleController::class, 'store'])->name('reports.schedule.store');
            Route::put('reports/schedule/{reportSchedule}', [ReportScheduleController::class, 'update'])->name('reports.schedule.update');
            Route::delete('reports/schedule/{reportSchedule}', [ReportScheduleController::class, 'destroy'])->name('reports.schedule.destroy');
            Route::post('reports/schedule/{reportSchedule}/test', [ReportScheduleController::class, 'test'])->name('reports.schedule.test');
        });

        Route::middleware('tenant.can:inventory.view')->group(function () {
            Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
            Route::get('inventory/movements', [InventoryController::class, 'movements'])->name('inventory.movements');
        });
        Route::middleware('tenant.can:inventory.manage')->group(function () {
            Route::post('inventory/adjustments', [InventoryController::class, 'adjust'])->name('inventory.adjust');
            Route::post('inventory/transfers', [InventoryController::class, 'transfer'])->name('inventory.transfer');
        });

        Route::middleware(['tenant.can:support.view', 'tenant.feature:support_chat'])->group(function () {
            Route::get('support', [SupportController::class, 'index'])->name('support.index');
            Route::post('support', [SupportController::class, 'store'])->name('support.store');
            Route::get('support/{supportConversation}', [SupportController::class, 'show'])->name('support.show');
            Route::post('support/{supportConversation}/messages', [SupportController::class, 'reply'])->name('support.reply');
            Route::post('support/{supportConversation}/read', [SupportController::class, 'markRead'])->name('support.read');
        });

        Route::middleware('tenant.can:team.manage')->group(function () {
            Route::get('team', [TeamController::class, 'index'])->name('team.index');
            Route::post('team', [TeamController::class, 'store'])->name('team.store');
            Route::put('team/{membership}', [TeamController::class, 'update'])->name('team.update');
            Route::put('team/{membership}/pos-pin', [TeamController::class, 'updatePosPin'])->name('team.pos-pin.update');
            Route::delete('team/{membership}', [TeamController::class, 'destroy'])->name('team.destroy');
        });
    });
