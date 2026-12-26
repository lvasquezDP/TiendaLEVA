<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\Billing\BillingManager;
use App\Services\Billing\PlanAccess;
use App\Services\Tenancy\UserLanding;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

class DashboardController extends Controller
{
    public function index(Request $request, BillingManager $billing, PlanAccess $planAccess, UserLanding $landing): Response|SymfonyResponse
    {
        $user = $request->user();

        if (! $landing->canAccessDashboard($user)) {
            $redirectUrl = $landing->redirectUrlFor($user);

            if ($redirectUrl !== null) {
                return Inertia::location($redirectUrl);
            }
        }

        $activeGateway = null;
        $gatewayConfigured = false;

        try {
            $activeGateway = $billing->activeGateway();
            $gatewayConfigured = $activeGateway?->isConfigured() ?? false;
        } catch (Throwable) {
            $activeGateway = null;
            $gatewayConfigured = false;
        }

        $tenants = $user
            ->tenants()
            ->with(['subscription.plan'])
            ->orderBy('name')
            ->get()
            ->map(function (Tenant $tenant) use ($user, $activeGateway, $gatewayConfigured, $planAccess, $billing): array {
                $subscription = $tenant->subscription;
                $plan = $subscription?->plan;
                $isOwner = (bool) $user->is_platform_admin
                    || $tenant->memberships()
                        ->where('user_id', $user->id)
                        ->where('role', 'owner')
                        ->exists();
                $providerMatches = $subscription !== null
                    && $activeGateway !== null
                    && $subscription->billing_provider === $activeGateway->name();
                $statusValue = $subscription?->status?->value;
                $canCheckout = $isOwner
                    && $gatewayConfigured
                    && $plan !== null
                    && ! ($statusValue === 'active' && $subscription?->provider_subscription_id !== null);
                $canPortal = $isOwner
                    && $gatewayConfigured
                    && $providerMatches
                    && $activeGateway !== null
                    && $activeGateway->supportsPortal()
                    && $subscription?->provider_customer_id !== null;
                $canCancel = $isOwner
                    && $gatewayConfigured
                    && $providerMatches
                    && in_array($statusValue, ['active', 'past_due'], true)
                    && $subscription?->provider_subscription_id !== null
                    && ! $subscription?->cancel_at_period_end;

                return [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                    'slug' => $tenant->slug,
                    'status' => $tenant->status,
                    'currency' => $tenant->currency,
                    'trial_ends_at' => $tenant->trial_ends_at?->toIso8601String(),
                    'subscription' => $subscription === null ? null : [
                        'status' => $subscription->status->value,
                        'status_label' => $subscription->status->label(),
                        'plan' => $plan?->name,
                        'current_period_start' => $subscription->current_period_start?->toIso8601String(),
                        'current_period_end' => $subscription->current_period_end?->toIso8601String(),
                        'billing_provider' => $subscription->billing_provider,
                        'provider_status' => $subscription->provider_status,
                        'cancel_at_period_end' => $subscription->cancel_at_period_end,
                        'grace_ends_at' => $subscription->grace_ends_at?->toIso8601String(),
                        'last_payment_at' => $subscription->last_payment_at?->toIso8601String(),
                        'last_payment_failed_at' => $subscription->last_payment_failed_at?->toIso8601String(),
                    ],
                    'plan' => $plan === null ? null : [
                        'id' => $plan->id,
                        'name' => $plan->name,
                        'description' => $plan->description,
                        'price' => $plan->price,
                        'currency' => $plan->currency,
                        'interval' => $plan->interval,
                        'features' => $plan->enabledFeatures(),
                    ],
                    'usage' => $plan === null ? [] : $planAccess->usageSummary($tenant),
                    'billing' => [
                        'active_provider' => $billing->activeProviderLabel(),
                        'configured' => $gatewayConfigured,
                        'can_manage' => $isOwner,
                        'can_checkout' => $canCheckout,
                        'can_portal' => $canPortal,
                        'can_cancel' => $canCancel,
                    ],
                ];
            });

        return Inertia::render('dashboard', [
            'tenants' => $tenants,
            'centralDomain' => (string) config('tenancy.central_domain'),
        ]);
    }
}
