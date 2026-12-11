<?php

namespace App\Http\Middleware;

use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantMembership
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = app(TenantContext::class)->get();

        if ($tenant === null) {
            abort(404);
        }

        $user = $request->user();

        if ($user === null) {
            abort(403);
        }

        if ($user->is_platform_admin) {
            return $next($request);
        }

        $membership = $user->memberships()
            ->where('tenant_id', $tenant->id)
            ->first();

        abort_if($membership === null, 403);

        $request->attributes->set('tenant_membership', $membership);

        return $next($request);
    }
}
