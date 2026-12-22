<?php

namespace App\Http\Middleware;

use App\Services\Billing\PlanAccess;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantFeature
{
    public function __construct(private readonly PlanAccess $planAccess) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $tenant = app(TenantContext::class)->get();

        abort_if($tenant === null, 404);

        if ($request->user()?->is_platform_admin) {
            return $next($request);
        }

        abort_unless(
            $this->planAccess->hasFeature($tenant, $feature),
            403,
            'Esta función no está incluida en tu paquete actual.',
        );

        return $next($request);
    }
}
