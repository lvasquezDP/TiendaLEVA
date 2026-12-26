<?php

namespace App\Http\Controllers\Tenant;

use App\Models\Plan;
use App\Services\Billing\BillingManager;
use App\Services\Billing\PlanAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class SubscriptionController extends TenantController
{
    public function index(Request $request, BillingManager $billing, PlanAccess $planAccess): Response
    {
        $tenant = $this->tenant();
        Gate::authorize('manageBilling', $tenant);

        $tenant->loadMissing('subscription.plan');
        $subscription = $tenant->subscription;
        $plan = $subscription?->plan;

        $activeGateway = null;
        $gatewayConfigured = false;

        try {
            $activeGateway = $billing->activeGateway();
            $gatewayConfigured = $activeGateway?->isConfigured() ?? false;
        } catch (Throwable) {
            $activeGateway = null;
            $gatewayConfigured = false;
        }

        $manual = $billing->isManual();
        $statusValue = $subscription?->status?->value;
        $providerMatches = $subscription !== null
            && $activeGateway !== null
            && $subscription->billing_provider === $activeGateway->name();
        $hasProviderSubscription = $subscription?->provider_subscription_id !== null;

        $canCheckout = $gatewayConfigured
            && $plan !== null
            && ! ($statusValue === 'active' && $hasProviderSubscription);
        $canPortal = $gatewayConfigured
            && $providerMatches
            && $activeGateway !== null
            && $activeGateway->supportsPortal()
            && $subscription?->provider_customer_id !== null;
        $cancelableStatus = in_array($statusValue, ['active', 'trialing', 'past_due'], true);
        $canCancel = $subscription !== null
            && $cancelableStatus
            && ! $subscription->cancel_at_period_end
            && ($manual || ($gatewayConfigured && $providerMatches && $hasProviderSubscription));

        return Inertia::render('tenant/subscription', [
            'tenantStatus' => $tenant->status,
            'subscription' => $subscription === null ? null : [
                'status' => $subscription->status->value,
                'status_label' => $subscription->status->label(),
                'current_period_start' => $subscription->current_period_start?->toIso8601String(),
                'current_period_end' => $subscription->current_period_end?->toIso8601String(),
                'billing_provider' => $subscription->billing_provider,
                'provider_status' => $subscription->provider_status,
                'cancel_at_period_end' => $subscription->cancel_at_period_end,
                'grace_ends_at' => $subscription->grace_ends_at?->toIso8601String(),
                'last_payment_at' => $subscription->last_payment_at?->toIso8601String(),
                'last_payment_failed_at' => $subscription->last_payment_failed_at?->toIso8601String(),
                'canceled_at' => $subscription->canceled_at?->toIso8601String(),
                'trial_ends_at' => $tenant->trial_ends_at?->toIso8601String(),
            ],
            'plan' => $plan === null ? null : [
                'id' => $plan->id,
                'name' => $plan->name,
                'description' => $plan->description,
                'price' => $plan->price,
                'currency' => $plan->currency,
                'interval' => $plan->interval,
                'features' => collect($plan->enabledFeatures())
                    ->map(fn (string $feature): array => [
                        'key' => $feature,
                        'label' => Plan::FEATURES[$feature] ?? $feature,
                    ])
                    ->values()
                    ->all(),
            ],
            'usage' => $planAccess->usageSummary($tenant),
            'billing' => [
                'active_provider' => $billing->activeProviderLabel(),
                'configured' => $gatewayConfigured,
                'manual' => $manual,
                'can_manage' => true,
                'can_checkout' => $canCheckout,
                'can_portal' => $canPortal,
                'can_cancel' => $canCancel,
            ],
        ]);
    }
}
