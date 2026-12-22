<?php

namespace App\Services\Billing;

use App\Exceptions\BillingException;
use App\Exceptions\BillingWebhookException;
use App\Services\Billing\Contracts\BillingGateway;

class BillingManager
{
    public function gatewayName(): string
    {
        return strtolower(trim((string) config('billing.gateway', 'manual')));
    }

    public function isManual(): bool
    {
        return $this->gatewayName() === 'manual' || $this->gatewayName() === '';
    }

    public function activeGateway(): ?BillingGateway
    {
        if ($this->isManual()) {
            return null;
        }

        return $this->gateway($this->gatewayName());
    }

    public function gateway(string $name): BillingGateway
    {
        return match (strtolower(trim($name))) {
            'stripe' => app(StripeGateway::class),
            'mercadopago' => app(MercadoPagoGateway::class),
            default => throw new BillingException('Proveedor de cobro no configurado o no soportado.'),
        };
    }

    public function webhookGateway(string $name): BillingGateway
    {
        return match (strtolower(trim($name))) {
            'stripe' => app(StripeGateway::class),
            'mercadopago' => app(MercadoPagoGateway::class),
            default => throw new BillingWebhookException('Proveedor de webhook no soportado.'),
        };
    }

    /**
     * @return array<string, string>
     */
    public function providers(): array
    {
        return [
            'stripe' => 'Stripe',
            'mercadopago' => 'MercadoPago',
        ];
    }

    public function activeProviderLabel(): ?string
    {
        if ($this->isManual()) {
            return null;
        }

        return $this->providers()[$this->gatewayName()] ?? null;
    }
}
