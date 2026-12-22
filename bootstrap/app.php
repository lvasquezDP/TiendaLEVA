<?php

use App\Http\Middleware\AuthenticatePosDevice;
use App\Http\Middleware\EnsureTenant;
use App\Http\Middleware\EnsureTenantFeature;
use App\Http\Middleware\EnsureTenantMembership;
use App\Http\Middleware\EnsureTenantPermission;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->append(ResolveTenant::class);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'webhooks/billing/*',
        ]);

        $middleware->alias([
            'tenant.required' => EnsureTenant::class,
            'tenant.member' => EnsureTenantMembership::class,
            'tenant.can' => EnsureTenantPermission::class,
            'tenant.feature' => EnsureTenantFeature::class,
            'pos.device' => AuthenticatePosDevice::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
