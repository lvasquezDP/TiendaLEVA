<?php

namespace App\Services\Billing;

use App\Exceptions\BillingException;
use App\Exceptions\BillingWebhookException;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\Contracts\BillingGateway;
use App\Support\TenantUrl;
use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class StripeGateway implements BillingGateway
{
    public function name(): string
    {
        return 'stripe';
    }

    public function label(): string
    {
        return 'Stripe';
    }

    public function isConfigured(): bool
    {
        return $this->secret() !== '' && $this->webhookSecret() !== '';
    }

    public function supportsPortal(): bool
    {
        return true;
    }

    public function startCheckout(Tenant $tenant, Plan $plan, User $actor): string
    {
        $priceId = trim((string) ($plan->stripe_price_id ?? ''));

        if ($priceId === '') {
            throw new BillingException('El paquete seleccionado no tiene un precio de Stripe configurado.');
        }

        $payload = [
            'mode' => 'subscription',
            'line_items' => [[
                'price' => $priceId,
                'quantity' => 1,
            ]],
            'success_url' => $this->returnUrl($tenant, ['billing' => 'success']),
            'cancel_url' => $this->returnUrl($tenant, ['billing' => 'cancelled']),
            'client_reference_id' => (string) $tenant->id,
            'customer_email' => $actor->email,
            'metadata' => [
                'tenant_id' => (string) $tenant->id,
                'plan_id' => (string) $plan->id,
            ],
            'subscription_data' => [
                'metadata' => [
                    'tenant_id' => (string) $tenant->id,
                    'plan_id' => (string) $plan->id,
                ],
            ],
        ];

        $response = $this->client()->asForm()->post($this->baseUrl().'/checkout/sessions', $payload);

        if (! $response->successful()) {
            throw new BillingException('No se pudo iniciar el cobro con Stripe (HTTP '.$response->status().').');
        }

        $url = $response->json('url');

        if (! is_string($url) || $url === '') {
            throw new BillingException('Stripe no devolvió una dirección de pago válida.');
        }

        return $url;
    }

    public function portalUrl(Tenant $tenant, Subscription $subscription): ?string
    {
        $customerId = trim((string) ($subscription->provider_customer_id ?? ''));

        if ($customerId === '') {
            return null;
        }

        $response = $this->client()->asForm()->post($this->baseUrl().'/billing_portal/sessions', [
            'customer' => $customerId,
            'return_url' => $this->returnUrl($tenant, ['billing' => 'portal']),
        ]);

        if (! $response->successful()) {
            throw new BillingException('No se pudo abrir el portal de pagos de Stripe (HTTP '.$response->status().').');
        }

        $url = $response->json('url');

        if (! is_string($url) || $url === '') {
            throw new BillingException('Stripe no devolvió una dirección del portal de pagos.');
        }

        return $url;
    }

    public function cancel(Tenant $tenant, Subscription $subscription): void
    {
        $subscriptionId = trim((string) ($subscription->provider_subscription_id ?? ''));

        if ($subscriptionId === '') {
            throw new BillingException('No hay una suscripción de Stripe activa para cancelar.');
        }

        $response = $this->client()->asForm()->post($this->baseUrl().'/subscriptions/'.$subscriptionId, [
            'cancel_at_period_end' => 'true',
        ]);

        if (! $response->successful()) {
            throw new BillingException('No se pudo cancelar la suscripción en Stripe (HTTP '.$response->status().').');
        }
    }

    public function verifyWebhook(Request $request): BillingWebhookEvent
    {
        $secret = $this->webhookSecret();

        if ($secret === '') {
            throw new BillingWebhookException('Webhook de Stripe no configurado.');
        }

        $signatureHeader = (string) $request->header('Stripe-Signature', '');

        if ($signatureHeader === '') {
            throw new BillingWebhookException('Firma de Stripe ausente.');
        }

        $rawPayload = (string) $request->getContent();
        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $signatureHeader) as $part) {
            $segments = explode('=', trim($part), 2);

            if (count($segments) !== 2) {
                continue;
            }

            if ($segments[0] === 't') {
                $timestamp = (int) $segments[1];
            } elseif ($segments[0] === 'v1') {
                $signatures[] = $segments[1];
            }
        }

        if ($timestamp === null || $signatures === []) {
            throw new BillingWebhookException('Firma de Stripe inválida.');
        }

        $tolerance = max(30, (int) config('billing.providers.stripe.webhook_tolerance_seconds', 300));

        if (abs(now()->timestamp - $timestamp) > $tolerance) {
            throw new BillingWebhookException('Firma de Stripe expirada.');
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$rawPayload, $secret);
        $valid = false;

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                $valid = true;
                break;
            }
        }

        if (! $valid) {
            throw new BillingWebhookException('Firma de Stripe inválida.');
        }

        $payload = json_decode($rawPayload, true);

        if (! is_array($payload) || ! is_string($payload['id'] ?? null) || ! is_string($payload['type'] ?? null)) {
            throw new BillingWebhookException('Evento de Stripe inválido.');
        }

        return new BillingWebhookEvent('stripe', $payload['id'], $payload['type'], $payload);
    }

    public function handleWebhook(BillingWebhookEvent $event, SubscriptionManager $subscriptions): void
    {
        $payload = $event->payload;
        $object = data_get($payload, 'data.object');

        if (! is_array($object)) {
            return;
        }

        switch ($event->type) {
            case 'checkout.session.completed':
                $this->handleCheckoutCompleted($object, $subscriptions);
                break;
            case 'customer.subscription.created':
            case 'customer.subscription.updated':
                $this->handleSubscriptionChanged($object, $subscriptions);
                break;
            case 'customer.subscription.deleted':
                $this->handleSubscriptionDeleted($object, $subscriptions);
                break;
            case 'invoice.paid':
                $this->handleInvoicePaid($object, $subscriptions);
                break;
            case 'invoice.payment_failed':
            case 'invoice.payment_action_required':
                $this->handleInvoiceFailed($object, $subscriptions);
                break;
        }
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function handleCheckoutCompleted(array $session, SubscriptionManager $subscriptions): void
    {
        $metadata = is_array($session['metadata'] ?? null) ? $session['metadata'] : [];
        $tenant = $this->tenantFromMetadata($metadata, $session['client_reference_id'] ?? null);

        if ($tenant === null) {
            return;
        }

        $subscriptions->attachProviderDetails(
            $tenant,
            'stripe',
            $this->normalizeId($session['customer'] ?? null),
            $this->normalizeId($session['subscription'] ?? null),
            $this->planFromMetadata($metadata),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleSubscriptionChanged(array $data, SubscriptionManager $subscriptions): void
    {
        $subscriptionId = $this->normalizeId($data['id'] ?? null);

        if ($subscriptionId === null) {
            return;
        }

        $metadata = is_array($data['metadata'] ?? null) ? $data['metadata'] : [];
        $local = Subscription::query()->where('provider_subscription_id', $subscriptionId)->first();
        $tenant = $local?->tenant ?? $this->tenantFromMetadata($metadata);

        if ($tenant === null) {
            return;
        }

        $local = $subscriptions->attachProviderDetails(
            $tenant,
            'stripe',
            $this->normalizeId($data['customer'] ?? null),
            $subscriptionId,
            $this->planFromMetadata($metadata),
        );

        $status = strtolower((string) ($data['status'] ?? ''));
        [$stripeStart, $stripeEnd] = $this->subscriptionPeriod($data);
        $periodStart = $stripeStart ?? $local->current_period_start ?? now();
        $periodEnd = $stripeEnd ?? $local->current_period_end ?? now()->addMonthNoOverflow();
        $cancelAtEnd = (bool) ($data['cancel_at_period_end'] ?? false);
        $plan = $local->plan;

        if ($plan === null) {
            return;
        }

        if (in_array($status, ['active', 'trialing'], true)) {
            $updated = $subscriptions->activateFromProvider(
                $tenant,
                $plan,
                'stripe',
                $this->normalizeId($data['customer'] ?? null),
                $subscriptionId,
                $periodStart,
                $periodEnd,
                $status,
            );

            if ($cancelAtEnd) {
                $subscriptions->markCancelAtPeriodEnd($updated, true, $status);
            }

            return;
        }

        if (in_array($status, ['past_due', 'unpaid', 'incomplete'], true)) {
            $subscriptions->markPastDue($local, $status);

            return;
        }

        if ($status === 'canceled') {
            if ($cancelAtEnd && $periodEnd->isFuture() && $local->status->value !== 'canceled') {
                $subscriptions->markCancelAtPeriodEnd($local, true, 'canceled');
            } else {
                $subscriptions->markCanceled($local, 'canceled');
            }

            return;
        }

        if ($status === 'incomplete_expired') {
            $subscriptions->markCanceled($local, $status);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function handleSubscriptionDeleted(array $data, SubscriptionManager $subscriptions): void
    {
        $subscriptionId = $this->normalizeId($data['id'] ?? null);

        if ($subscriptionId === null) {
            return;
        }

        $local = Subscription::query()->where('provider_subscription_id', $subscriptionId)->first();

        if ($local !== null) {
            $subscriptions->markCanceled($local, 'canceled');
        }
    }

    /**
     * @param  array<string, mixed>  $invoice
     */
    private function handleInvoicePaid(array $invoice, SubscriptionManager $subscriptions): void
    {
        $subscriptionId = $this->subscriptionIdFromInvoice($invoice);

        if ($subscriptionId === null) {
            return;
        }

        $local = Subscription::query()->where('provider_subscription_id', $subscriptionId)->first();

        if ($local === null) {
            return;
        }

        $period = data_get($invoice, 'lines.data.0.period', []);
        $periodStart = $this->timestamp(is_array($period) ? ($period['start'] ?? null) : null)
            ?? $local->current_period_start
            ?? now();
        $periodEnd = $this->timestamp(is_array($period) ? ($period['end'] ?? null) : null)
            ?? $local->current_period_end
            ?? now()->addMonthNoOverflow();

        $subscriptions->renewFromProvider($local, $periodStart, $periodEnd, 'active');
    }

    /**
     * @param  array<string, mixed>  $invoice
     */
    private function handleInvoiceFailed(array $invoice, SubscriptionManager $subscriptions): void
    {
        $subscriptionId = $this->subscriptionIdFromInvoice($invoice);

        if ($subscriptionId === null) {
            return;
        }

        $local = Subscription::query()->where('provider_subscription_id', $subscriptionId)->first();

        if ($local !== null) {
            $subscriptions->markPastDue($local, 'past_due');
        }
    }

    /**
     * Stripe API 2026+ moved the subscription billing period to items.data[].
     *
     * @param  array<string, mixed>  $data
     * @return array{0: Carbon|null, 1: Carbon|null}
     */
    private function subscriptionPeriod(array $data): array
    {
        $start = $this->timestamp($data['current_period_start'] ?? null);
        $end = $this->timestamp($data['current_period_end'] ?? null);
        $items = $data['items']['data'] ?? null;

        if (is_array($items)) {
            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $start ??= $this->timestamp($item['current_period_start'] ?? null);
                $end ??= $this->timestamp($item['current_period_end'] ?? null);
            }
        }

        return [$start, $end];
    }

    /**
     * @param  array<string, mixed>  $invoice
     */
    private function subscriptionIdFromInvoice(array $invoice): ?string
    {
        return $this->normalizeId($invoice['subscription'] ?? null)
            ?? $this->normalizeId(data_get($invoice, 'subscription_details.subscription'))
            ?? $this->normalizeId(data_get($invoice, 'parent.subscription_details.subscription'))
            ?? $this->normalizeId(data_get($invoice, 'lines.data.0.parent.subscription_item_details.subscription'));
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function tenantFromMetadata(array $metadata, mixed $fallbackId = null): ?Tenant
    {
        $tenantId = $metadata['tenant_id'] ?? $fallbackId;

        if (! is_numeric($tenantId)) {
            return null;
        }

        return Tenant::query()->find((int) $tenantId);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function planFromMetadata(array $metadata): ?Plan
    {
        $planId = $metadata['plan_id'] ?? null;

        return is_numeric($planId) ? Plan::query()->find((int) $planId) : null;
    }

    private function normalizeId(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value['id'] ?? null;
        }

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function timestamp(mixed $value): ?Carbon
    {
        return is_numeric($value) ? Carbon::createFromTimestamp((int) $value, 'UTC') : null;
    }

    private function client(): PendingRequest
    {
        $secret = $this->secret();

        if ($secret === '') {
            throw new BillingException('Stripe no está configurado.');
        }

        $request = Http::timeout(30)
            ->acceptJson()
            ->withToken($secret);

        $caBundle = config('billing.ca_bundle');

        if (is_string($caBundle) && trim($caBundle) !== '') {
            $request = $request->withOptions(['verify' => trim($caBundle)]);
        }

        return $request;
    }

    private function secret(): string
    {
        return trim((string) config('billing.providers.stripe.secret', ''));
    }

    private function webhookSecret(): string
    {
        return trim((string) config('billing.providers.stripe.webhook_secret', ''));
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('billing.providers.stripe.base_url', 'https://api.stripe.com/v1'), '/');
    }

    /**
     * @param  array<string, string>  $query
     */
    private function returnUrl(Tenant $tenant, array $query): string
    {
        $plan = $tenant->subscription?->plan;

        if ($plan !== null && $plan->hasFeature('multi_store')) {
            return route('dashboard', $query);
        }

        return TenantUrl::subscription($tenant, $query);
    }
}
