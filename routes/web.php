<?php

use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', function (Request $request) {
        $tenants = $request->user()
            ->tenants()
            ->orderBy('name')
            ->get()
            ->map(fn (Tenant $tenant): array => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'status' => $tenant->status,
                'currency' => $tenant->currency,
                'trial_ends_at' => $tenant->trial_ends_at?->toIso8601String(),
            ]);

        return Inertia::render('dashboard', [
            'tenants' => $tenants,
            'centralDomain' => (string) config('tenancy.central_domain'),
        ]);
    })->name('dashboard');
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
