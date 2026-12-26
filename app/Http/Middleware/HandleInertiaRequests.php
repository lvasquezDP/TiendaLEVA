<?php

namespace App\Http\Middleware;

use App\Services\Billing\PlanAccess;
use App\Services\Support\SupportManager;
use App\Tenancy\TenantAccess;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return array_merge(parent::share($request), [
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user(),
            ],
            'tenant' => fn (): ?array => app(TenantContext::class)->get()
                ?->only(['id', 'name', 'slug', 'currency', 'timezone', 'status']),
            'tenantRole' => fn (): ?string => app(TenantAccess::class)
                ->role($request->user(), app(TenantContext::class)->get())?->value,
            'tenantPermissions' => fn (): array => app(TenantAccess::class)
                ->permissions($request->user(), app(TenantContext::class)->get()),
            'isPlatformAdmin' => fn (): bool => (bool) $request->user()?->is_platform_admin,
            'tenantFeatures' => function (): array {
                $tenant = app(TenantContext::class)->get();

                return $tenant === null ? [] : app(PlanAccess::class)->featureMap($tenant);
            },
            'supportUnreadCount' => function () use ($request): int {
                $user = $request->user();
                $tenant = app(TenantContext::class)->get();

                if ($user === null || $tenant === null) {
                    return 0;
                }

                if (! app(TenantAccess::class)->can($user, $tenant, 'support.view')) {
                    return 0;
                }

                return app(SupportManager::class)->unreadCountForTenant($tenant, $user);
            },
            'flash' => [
                'success' => fn (): ?string => $request->session()->get('success'),
                'error' => fn (): ?string => $request->session()->get('error'),
            ],
        ]);
    }
}
