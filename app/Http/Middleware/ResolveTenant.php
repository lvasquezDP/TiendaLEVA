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
        app(TenantContext::class)->forget();

        $allowSuspended = $request->is('app/suscripcion', 'app/suscripcion/*');
        $tenant = $this->fromDomain($request, $allowSuspended) ?? $this->fromHeader($request, $allowSuspended);

        if ($tenant !== null) {
            app(TenantContext::class)->set($tenant);
        }

        return $next($request);
    }

    private function fromHeader(Request $request, bool $allowSuspended): ?Tenant
    {
        if (! app()->environment(['local', 'testing'])) {
            return null;
        }

        $value = $request->header((string) config('tenancy.header', 'X-Tenant'));

        if (! is_string($value) || $value === '') {
            return null;
        }

        return $this->findActive($value, $allowSuspended);
    }

    private function fromDomain(Request $request, bool $allowSuspended): ?Tenant
    {
        $host = strtolower($request->getHost());
        $central = strtolower((string) config('tenancy.central_domain'));

        if ($central !== '' && $host !== $central && str_ends_with($host, '.'.$central)) {
            $slug = substr($host, 0, -strlen('.'.$central));

            if ($slug !== '' && ! str_contains($slug, '.')) {
                return $this->findActive($slug, $allowSuspended);
            }
        }

        return $this->findActive($host, $allowSuspended);
    }

    private function findActive(string $value, bool $allowSuspended = false): ?Tenant
    {
        return Tenant::query()
            ->when(
                $allowSuspended,
                fn ($query) => $query->whereIn('status', ['active', 'suspended']),
                fn ($query) => $query->where('status', 'active'),
            )
            ->where(function ($query) use ($value): void {
                $query->where('slug', $value)->orWhere('domain', $value);
            })
            ->first();
    }
}
