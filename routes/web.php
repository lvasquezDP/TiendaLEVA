<?php

use App\Http\Controllers\Pos\PosShellController;
use App\Http\Controllers\SupportAttachmentController;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('support/attachments/{supportAttachment}', [SupportAttachmentController::class, 'download'])
        ->name('support.attachments.download');

    Route::get('dashboard', function (Request $request) {
        $tenants = $request->user()
            ->tenants()
            ->with(['subscription.plan'])
            ->orderBy('name')
            ->get()
            ->map(fn (Tenant $tenant): array => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'status' => $tenant->status,
                'currency' => $tenant->currency,
                'trial_ends_at' => $tenant->trial_ends_at?->toIso8601String(),
                'subscription' => $tenant->subscription === null ? null : [
                    'status' => $tenant->subscription->status->value,
                    'status_label' => $tenant->subscription->status->label(),
                    'plan' => $tenant->subscription->plan?->name,
                    'current_period_end' => $tenant->subscription->current_period_end?->toIso8601String(),
                ],
            ]);

        return Inertia::render('dashboard', [
            'tenants' => $tenants,
            'centralDomain' => (string) config('tenancy.central_domain'),
        ]);
    })->name('dashboard');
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
