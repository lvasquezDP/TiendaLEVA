<?php

use App\Http\Controllers\Auth\AuthHandoffController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BillingWebhookController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Pos\PosShellController;
use App\Http\Controllers\SupportAttachmentController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::post('webhooks/billing/{provider}', [BillingWebhookController::class, 'handle'])
    ->name('billing.webhook');

Route::get('auth/handoff/{user}', AuthHandoffController::class)
    ->middleware('throttle:30,1')
    ->name('auth.handoff');

Route::middleware(['auth'])->group(function () {
    Route::get('support/attachments/{supportAttachment}', [SupportAttachmentController::class, 'download'])
        ->name('support.attachments.download');

    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::post('billing/{tenant}/checkout', [BillingController::class, 'checkout'])->name('billing.checkout');
    Route::post('billing/{tenant}/portal', [BillingController::class, 'portal'])->name('billing.portal');
    Route::post('billing/{tenant}/cancel', [BillingController::class, 'cancel'])->name('billing.cancel');
});

Route::middleware(['tenant.required'])
    ->prefix('pos')
    ->name('pos.')
    ->group(function (): void {
        Route::get('manifest.webmanifest', [PosShellController::class, 'manifest'])->name('manifest');
        Route::get('sw.js', [PosShellController::class, 'serviceWorker'])->name('service-worker');
        Route::get('icon.svg', [PosShellController::class, 'icon'])->name('icon');

        Route::get('/', [PosShellController::class, 'show'])->name('home');
        Route::get('/{any?}', [PosShellController::class, 'show'])
            ->where('any', '.*')
            ->name('fallback');
    });

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
require __DIR__.'/tenant.php';
