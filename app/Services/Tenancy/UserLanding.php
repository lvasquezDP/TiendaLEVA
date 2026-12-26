<?php

namespace App\Services\Tenancy;

use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class UserLanding
{
    public function canAccessDashboard(User $user): bool
    {
        if ($user->is_platform_admin) {
            return true;
        }

        $memberships = $this->membershipsFor($user);

        if ($memberships->isEmpty()) {
            return true;
        }

        return $memberships->contains(function (Membership $membership): bool {
            if ($membership->role !== 'owner') {
                return false;
            }

            $plan = $membership->tenant?->subscription?->plan;

            return $plan !== null && $plan->hasFeature('multi_store');
        });
    }

    public function homeUrl(User $user): string
    {
        if ($user->is_platform_admin) {
            return route('dashboard', absolute: false);
        }

        $tenant = $this->primaryTenantFor($user);

        if ($tenant === null) {
            return route('dashboard', absolute: false);
        }

        return $this->appUrlFor($tenant);
    }

    public function appUrlFor(Tenant $tenant): string
    {
        if ($tenant->status !== 'active') {
            return TenantUrl::subscription($tenant);
        }

        return TenantUrl::app($tenant);
    }

    /**
     * @param  array<string, string>  $query
     */
    public function loginUrl(User $user, array $query = []): string
    {
        if ($user->is_platform_admin) {
            return route('dashboard', $query);
        }

        $tenant = $this->primaryTenantFor($user);

        if ($tenant === null) {
            return route('dashboard', $query);
        }

        $target = $this->appUrlFor($tenant);

        if ($query !== []) {
            $target .= (str_contains($target, '?') ? '&' : '?').http_build_query($query);
        }

        return $this->handoffWhenNeeded($user, $tenant, $target);
    }

    public function loginUrlTo(User $user, Tenant $tenant, string $targetUrl): string
    {
        return $this->handoffWhenNeeded($user, $tenant, $targetUrl);
    }

    public function handoffWhenNeeded(User $user, Tenant $tenant, string $targetUrl): string
    {
        if ($this->sessionCookieCovers($tenant)) {
            return $targetUrl;
        }

        $path = parse_url($targetUrl, PHP_URL_PATH) ?: '/app';
        $query = parse_url($targetUrl, PHP_URL_QUERY);
        $appPath = $path.($query !== null && $query !== '' ? '?'.$query : '');

        return TenantUrl::for($tenant).URL::temporarySignedRoute('auth.handoff', now()->addMinutes(5), [
            'user' => $user->getKey(),
            'redirect' => $appPath,
        ], absolute: false);
    }

    private function sessionCookieCovers(Tenant $tenant): bool
    {
        $domain = ltrim((string) config('session.domain'), '.');

        if ($domain === '' || in_array($domain, ['localhost', '127.0.0.1'], true)) {
            return false;
        }

        $host = parse_url(TenantUrl::for($tenant), PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return false;
        }

        return strtolower($host) === strtolower($domain)
            || str_ends_with(strtolower($host), '.'.strtolower($domain));
    }

    public function redirectUrlFor(User $user): ?string
    {
        if ($user->is_platform_admin) {
            return null;
        }

        $tenant = $this->primaryTenantFor($user);

        return $tenant === null ? null : $this->appUrlFor($tenant);
    }

    public function primaryTenantFor(User $user): ?Tenant
    {
        $memberships = $this->membershipsFor($user);

        if ($memberships->isEmpty()) {
            return null;
        }

        $active = $memberships->first(fn (Membership $membership): bool => $membership->tenant?->status === 'active');

        return ($active ?? $memberships->first())?->tenant;
    }

    /**
     * Redirige de forma segura entre dominios: Inertia necesita una respuesta
     * de ubicación para navegaciones completas cuando el destino es otro host.
     */
    public function redirectResponse(string $url): SymfonyResponse
    {
        $request = request();

        if ($request instanceof Request && $request->header('X-Inertia') && $this->isForeignUrl($url, $request)) {
            return Inertia::location($url);
        }

        return redirect()->to($url);
    }

    private function isForeignUrl(string $url, Request $request): bool
    {
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['host'])) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? $request->getScheme()));
        $host = strtolower((string) $parts['host']);
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);

        return $scheme !== strtolower($request->getScheme())
            || $host !== strtolower($request->getHost())
            || (int) $port !== (int) $request->getPort();
    }

    /**
     * @return Collection<int, Membership>
     */
    private function membershipsFor(User $user): Collection
    {
        return $user->memberships()
            ->with(['tenant' => fn ($query) => $query->withoutGlobalScopes()->with('subscription.plan')])
            ->orderBy('id')
            ->get()
            ->filter(fn (Membership $membership): bool => $membership->tenant !== null)
            ->values();
    }
}
