<?php

namespace App\Providers;

use App\Models\Tenant;
use App\Policies\TenantPolicy;
use App\Services\Purchasing\Extraction\Ocr\ProcessRunner;
use App\Services\Purchasing\Extraction\Ocr\SymfonyProcessRunner;
use App\Tenancy\PosDeviceContext;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(TenantContext::class);
        $this->app->singleton(PosDeviceContext::class);
        $this->app->bind(ProcessRunner::class, SymfonyProcessRunner::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Tenant::class, TenantPolicy::class);

        if ($this->app->environment('local')) {
            Vite::useHotFile(base_path('.vite/hot'));
        }
    }
}
