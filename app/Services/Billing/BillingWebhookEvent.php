<?php

namespace App\Services\Billing;

final readonly class BillingWebhookEvent
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $provider,
        public string $eventId,
        public string $type,
        public array $payload,
    ) {}
}
