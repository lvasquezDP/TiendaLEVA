<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateTenantSettingsRequest;
use App\Models\Tenant;
use App\Services\Tenancy\UserLanding;
use App\Tenancy\TenantContext;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TenantSettingsController extends Controller
{
    public function edit(Request $request, Tenant $tenant): Response
    {
        Gate::authorize('update', $tenant);

        $tenant->load('subscription.plan');
        $footer = $tenant->settings()->where('key', 'receipt.footer')->first();

        return Inertia::render('settings/tenant', [
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'domain' => $tenant->domain,
                'currency' => $tenant->currency,
                'timezone' => $tenant->timezone,
                'subscription' => $tenant->subscription === null ? null : [
                    'status_label' => $tenant->subscription->status->label(),
                    'plan' => $tenant->subscription->plan?->name,
                    'current_period_end' => $tenant->subscription->current_period_end?->toIso8601String(),
                ],
            ],
            'receiptFooter' => (string) data_get($footer?->value, 'text', ''),
            'currencies' => config('tenancy.currencies', []),
            'timezones' => DateTimeZone::listIdentifiers(),
            'centralDomain' => (string) config('tenancy.central_domain'),
            'onboarding' => $request->boolean('onboarding'),
            'workspace' => app(TenantContext::class)->has(),
        ]);
    }

    public function update(UpdateTenantSettingsRequest $request, Tenant $tenant, UserLanding $landing): RedirectResponse
    {
        $validated = $request->validated();

        $tenant->update([
            'name' => $validated['name'],
            'currency' => $validated['currency'],
            'timezone' => $validated['timezone'],
        ]);

        $tenant->settings()->updateOrCreate(
            ['key' => 'receipt.footer'],
            ['value' => ['text' => $validated['receipt_footer'] ?? '']],
        );

        if (app(TenantContext::class)->has()) {
            return to_route('tenant.dashboard')->with('success', 'Configuración de la tienda actualizada.');
        }

        session()->flash('success', 'Configuración de la tienda actualizada.');

        return $landing->redirectResponse($landing->handoffWhenNeeded($request->user(), $tenant, $landing->appUrlFor($tenant)));
    }
}
