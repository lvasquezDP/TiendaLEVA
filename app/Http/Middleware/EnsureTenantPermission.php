<?php

namespace App\Http\Middleware;

use App\Tenancy\TenantAccess;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantPermission
{
    public function __construct(private readonly TenantAccess $access) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $tenant = app(TenantContext::class)->get();

        abort_if($tenant === null, 404);

        abort_unless($this->access->can($request->user(), $tenant, $permission), 403);

        return $next($request);
    }
}
