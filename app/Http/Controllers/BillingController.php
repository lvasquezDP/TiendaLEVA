<?php

namespace App\Http\Controllers;

use App\Exceptions\BillingException;
use App\Models\Tenant;
use App\Services\Billing\BillingManager;
use App\Services\Billing\SubscriptionManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class BillingController extends Controller
{
    public function checkout(
        Request $request,
        Tenant $tenant,
        BillingManager $billing,
        SubscriptionManager $subscriptions,
    ): mixed {
        Gate::authorize('manageBilling', $tenant);

        $tenant->loadMissing('subscription.plan');
        $plan = $tenant->subscription?->plan;

        if ($plan === null) {
            throw new BillingException('La tienda no tiene un paquete asignado.');
        }

        $gateway = $billing->activeGateway();

        if ($gateway === null || ! $gateway->isConfigured()) {
            throw new BillingException('El cobro automático no está configurado. Usa la activación manual o configura BILLING_GATEWAY y sus credenciales.');
        }

        if ($tenant->subscription?->status?->value === 'active' && $tenant->subscription->provider_subscription_id !== null) {
            throw new BillingException('Ya tienes una suscripción activa. Puedes gestionar tu método de pago desde esta misma cuenta.');
        }

        $url = $gateway->startCheckout($tenant, $plan, $request->user());

        return Inertia::location($url);
    }

    public function portal(Request $request, Tenant $tenant, BillingManager $billing): mixed
    {
        Gate::authorize('manageBilling', $tenant);

        $tenant->loadMissing('subscription');
        $subscription = $tenant->subscription;
        $gateway = $billing->activeGateway();

        if ($gateway === null || ! $gateway->isConfigured()) {
            throw new BillingException('El cobro automático no está configurado.');
        }

        if ($subscription === null || $subscription->billing_provider !== $gateway->name()) {
            throw new BillingException('No hay una suscripción de '.$gateway->label().' para gestionar.');
        }

        if (! $gateway->supportsPortal()) {
            throw new BillingException($gateway->label().' no ofrece un portal de pagos. Puedes cancelar y volver a suscribirte.');
        }

        $url = $gateway->portalUrl($tenant, $subscription);

        if ($url === null) {
            throw new BillingException('Aún no hay un cliente de pago registrado en '.$gateway->label().'.');
        }

        return Inertia::location($url);
    }

    public function cancel(
        Request $request,
        Tenant $tenant,
        BillingManager $billing,
        SubscriptionManager $subscriptions,
    ): RedirectResponse {
        Gate::authorize('manageBilling', $tenant);

        $tenant->loadMissing('subscription');
        $subscription = $tenant->subscription;

        if ($billing->isManual()) {
            if ($subscription === null) {
                throw new BillingException('La tienda no tiene una suscripción registrada.');
            }

            if (! in_array($subscription->status->value, ['active', 'trialing', 'past_due'], true)) {
                throw new BillingException('No hay una suscripción activa para cancelar.');
            }

            if ($subscription->cancel_at_period_end) {
                return back()->with('error', 'La suscripción ya está programada para cancelarse al final del periodo actual.');
            }

            $subscriptions->markCancelAtPeriodEnd($subscription, true, $subscription->provider_status);

            return back()->with('success', 'Tu suscripción se cancelará al final del periodo actual. Mientras tanto conservas el acceso.');
        }

        $gateway = $billing->activeGateway();

        if ($gateway === null || ! $gateway->isConfigured()) {
            throw new BillingException('El cobro automático no está configurado.');
        }

        if ($subscription === null || $subscription->billing_provider !== $gateway->name() || $subscription->provider_subscription_id === null) {
            throw new BillingException('No hay una suscripción de '.$gateway->label().' activa para cancelar.');
        }

        if ($subscription->cancel_at_period_end) {
            return back()->with('error', 'La suscripción ya está programada para cancelarse al final del periodo actual.');
        }

        $gateway->cancel($tenant, $subscription);
        $subscriptions->markCancelAtPeriodEnd($subscription, true, $subscription->provider_status);

        return back()->with('success', 'Tu suscripción se cancelará al final del periodo actual. Mientras tanto conservas el acceso.');
    }
}
