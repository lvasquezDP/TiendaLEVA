<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->fromDomain($request) ?? $this->fromHeader($request);

        if ($tenant !== null) {
            app(TenantContext::class)->set($tenant);
        }

        return $next($request);
    }

    private function fromHeader(Request $request): ?Tenant
    {
        if (! app()->environment(['local', 'testing'])) {
            return null;
        }

        $value = $request->header((string) config('tenancy.header', 'X-Tenant'));

        if (! is_string($value) || $value === '') {
            return null;
        }

        return $this->findActive($value);
    }

    private function fromDomain(Request $request): ?Tenant
    {
        $host = strtolower($request->getHost());
        $central = strtolower((string) config('tenancy.central_domain'));

        if ($central !== '' && $host !== $central && str_ends_with($host, '.'.$central)) {
            $slug = substr($host, 0, -strlen('.'.$central));

            if ($slug !== '' && ! str_contains($slug, '.')) {
                return $this->findActive($slug);
            }
        }

        return $this->findActive($host);
    }

    private function findActive(string $value): ?Tenant
    {
        return Tenant::query()
            ->where('status', 'active')
            ->where(function ($query) use ($value): void {
                $query->where('slug', $value)->orWhere('domain', $value);
            })
            ->first();
    }
}
