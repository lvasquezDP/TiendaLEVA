<?php

namespace App\Services\Billing;

use App\Enums\SubscriptionStatus;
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
use Throwable;

class MercadoPagoGateway implements BillingGateway
{
    public function name(): string
    {
        return 'mercadopago';
    }

    public function label(): string
    {
        return 'MercadoPago';
    }

    public function isConfigured(): bool
    {
        return $this->accessToken() !== '' && $this->webhookSecret() !== '';
    }

    public function supportsPortal(): bool
    {
        return false;
    }

    private function backUrl(Tenant $tenant): string
    {
        $configured = trim((string) config('billing.providers.mercadopago.back_url', ''));

        if ($configured !== '') {
            return $configured;
        }

        $plan = $tenant->subscription?->plan;

        if ($plan !== null && $plan->hasFeature('multi_store')) {
            return route('dashboard', ['billing' => 'success']);
        }

        return TenantUrl::subscription($tenant, ['billing' => 'success']);
    }

    public function startCheckout(Tenant $tenant, Plan $plan, User $actor): string
    {
        if ((float) $plan->price <= 0) {
            throw new BillingException('El paquete seleccionado no tiene un precio mayor que cero.');
        }

        $frequency = $plan->interval === 'yearly' ? 12 : 1;

        $response = $this->client()->post($this->baseUrl().'/preapproval', [
            'reason' => 'Suscripción '.$plan->name.' - '.$tenant->name,
            'external_reference' => (string) $tenant->id,
            'payer_email' => $actor->email,
            'back_url' => $this->backUrl($tenant),
            'status' => 'pending',
            'auto_recurring' => [
                'frequency' => $frequency,
                'frequency_type' => 'months',
                'transaction_amount' => (float) $plan->price,
                'currency_id' => strtoupper((string) ($plan->currency ?: 'MXN')),
            ],
        ]);

        if (! $response->successful()) {
            throw new BillingException('No se pudo iniciar el cobro con MercadoPago (HTTP '.$response->status().').');
        }

        $sandbox = (bool) config('billing.providers.mercadopago.sandbox', false);
        $url = $sandbox
            ? ($response->json('sandbox_init_point') ?? $response->json('init_point'))
            : ($response->json('init_point') ?? $response->json('sandbox_init_point'));

        if (! is_string($url) || $url === '') {
            throw new BillingException('MercadoPago no devolvió una dirección de pago válida.');
        }

        return $url;
    }

    public function portalUrl(Tenant $tenant, Subscription $subscription): ?string
    {
        return null;
    }

    public function cancel(Tenant $tenant, Subscription $subscription): void
    {
        $preapprovalId = trim((string) ($subscription->provider_subscription_id ?? ''));

        if ($preapprovalId === '') {
            throw new BillingException('No hay una suscripción de MercadoPago activa para cancelar.');
        }

        $response = $this->client()->put($this->baseUrl().'/preapproval/'.$preapprovalId, [
            'status' => 'cancelled',
        ]);

        if (! $response->successful()) {
            throw new BillingException('No se pudo cancelar la suscripción en MercadoPago (HTTP '.$response->status().').');
        }
    }

    public function verifyWebhook(Request $request): BillingWebhookEvent
    {
        $secret = $this->webhookSecret();

        if ($secret === '') {
            throw new BillingWebhookException('Webhook de MercadoPago no configurado.');
        }

        $payload = json_decode((string) $request->getContent(), true);

        if (! is_array($payload)) {
            throw new BillingWebhookException('Evento de MercadoPago inválido.');
        }

        $signatureHeader = (string) $request->header('x-signature', '');
        $requestId = (string) $request->header('x-request-id', '');
        $dataId = $payload['data']['id'] ?? $request->query('data_id') ?? $request->query('data.id');

        if ($signatureHeader === '' || $requestId === '' || ! is_scalar($dataId) || (string) $dataId === '') {
            throw new BillingWebhookException('Firma de MercadoPago ausente.');
        }

        $timestamp = null;
        $signature = null;

        foreach (explode(',', $signatureHeader) as $part) {
            $segments = explode('=', trim($part), 2);

            if (count($segments) !== 2) {
                continue;
            }

            if ($segments[0] === 'ts') {
                $timestamp = $segments[1];
            } elseif ($segments[0] === 'v1') {
                $signature = $segments[1];
            }
        }

        if ($timestamp === null || $signature === null) {
            throw new BillingWebhookException('Firma de MercadoPago inválida.');
        }

        $dataIdString = strtolower((string) $dataId);
        $manifest = 'id:'.$dataIdString.';request-id:'.$requestId.';ts:'.$timestamp.';';
        $expected = hash_hmac('sha256', $manifest, $secret);

        if (! hash_equals($expected, $signature)) {
            throw new BillingWebhookException('Firma de MercadoPago inválida.');
        }

        $type = (string) ($payload['type'] ?? $payload['action'] ?? $request->query('type', 'unknown'));
        $eventId = isset($payload['id']) && is_scalar($payload['id'])
            ? (string) $payload['id']
            : $type.':'.(string) $dataId;

        return new BillingWebhookEvent('mercadopago', $eventId, $type, $payload);
    }

    public function handleWebhook(BillingWebhookEvent $event, SubscriptionManager $subscriptions): void
    {
        $type = strtolower($event->type);
        $dataId = $event->payload['data']['id'] ?? null;

        if (! is_scalar($dataId) || (string) $dataId === '') {
            return;
        }

        $dataId = (string) $dataId;

        if (str_contains($type, 'preapproval')) {
            $this->handlePreapprovalData($this->fetch('/preapproval/'.$dataId), $subscriptions);

            return;
        }

        if (str_contains($type, 'authorized_payment') || str_contains($type, 'authorized-payment')) {
            $authorizedPayment = $this->fetch('/authorized_payments/'.$dataId);
            $preapprovalId = $this->normalizeId($authorizedPayment['preapproval_id'] ?? null);
            $paymentStatus = strtolower((string) ($authorizedPayment['status'] ?? ''));

            if ($preapprovalId === null) {
                return;
            }

            $local = Subscription::query()->where('provider_subscription_id', $preapprovalId)->first();

            if (in_array($paymentStatus, ['rejected', 'cancelled', 'canceled'], true)) {
                if ($local !== null) {
                    $subscriptions->markPastDue($local, 'payment_'.$paymentStatus);
                }

                return;
            }

            $this->handlePreapprovalData($this->fetch('/preapproval/'.$preapprovalId), $subscriptions);
        }
    }

    /**
     * @param  array<string, mixed>  $preapproval
     */
    private function handlePreapprovalData(array $preapproval, SubscriptionManager $subscriptions): void
    {
        $preapprovalId = $this->normalizeId($preapproval['id'] ?? null);

        if ($preapprovalId === null) {
            return;
        }

        $externalReference = (string) ($preapproval['external_reference'] ?? '');
        $tenant = is_numeric($externalReference) ? Tenant::query()->find((int) $externalReference) : null;

        if ($tenant === null) {
            $existing = Subscription::query()->where('provider_subscription_id', $preapprovalId)->with('tenant')->first();
            $tenant = $existing?->tenant;
        }

        if ($tenant === null) {
            return;
        }

        $local = $subscriptions->attachProviderDetails(
            $tenant,
            'mercadopago',
            $this->normalizeId($preapproval['payer_id'] ?? null),
            $preapprovalId,
            null,
        );

        $status = strtolower((string) ($preapproval['status'] ?? ''));
        $nextPayment = $this->parseDate($preapproval['next_payment_date'] ?? null);
        $periodEnd = $nextPayment ?? $local->current_period_end ?? now()->addMonthNoOverflow();
        $plan = $local->plan;

        if ($plan === null) {
            return;
        }

        if ($status === 'authorized') {
            if ($local->status === SubscriptionStatus::Active) {
                $subscriptions->renewFromProvider($local, now(), $periodEnd, 'authorized');
            } else {
                $subscriptions->activateFromProvider(
                    $tenant,
                    $plan,
                    'mercadopago',
                    $this->normalizeId($preapproval['payer_id'] ?? null),
                    $preapprovalId,
                    now(),
                    $periodEnd,
                    'authorized',
                );
            }

            return;
        }

        if ($status === 'paused') {
            $subscriptions->markPastDue($local, 'paused');

            return;
        }

        if (in_array($status, ['cancelled', 'canceled'], true)) {
            if ($local->cancel_at_period_end && $local->current_period_end !== null && $local->current_period_end->isFuture() && $local->status->value !== 'canceled') {
                $subscriptions->markCancelAtPeriodEnd($local, true, 'cancelled');
            } else {
                $subscriptions->markCanceled($local, 'cancelled');
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function fetch(string $path): array
    {
        $response = $this->client()->get($this->baseUrl().$path);

        if (! $response->successful()) {
            throw new BillingException('MercadoPago respondió con error (HTTP '.$response->status().').');
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new BillingException('MercadoPago devolvió una respuesta inválida.');
        }

        return $data;
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->utc();
        } catch (Throwable) {
            return null;
        }
    }

    private function normalizeId(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value['id'] ?? null;
        }

        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    private function client(): PendingRequest
    {
        $token = $this->accessToken();

        if ($token === '') {
            throw new BillingException('MercadoPago no está configurado.');
        }

        $request = Http::timeout(max(10, (int) config('billing.providers.mercadopago.timeout', 30)))
            ->acceptJson()
            ->withToken($token);

        $caBundle = config('billing.ca_bundle');

        if (is_string($caBundle) && trim($caBundle) !== '') {
            $request = $request->withOptions(['verify' => trim($caBundle)]);
        }

        return $request;
    }

    private function accessToken(): string
    {
        return trim((string) config('billing.providers.mercadopago.access_token', ''));
    }

    private function webhookSecret(): string
    {
        return trim((string) config('billing.providers.mercadopago.webhook_secret', ''));
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('billing.providers.mercadopago.base_url', 'https://api.mercadopago.com'), '/');
    }
}
