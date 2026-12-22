<?php

namespace App\Services\Billing\Contracts;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\BillingWebhookEvent;
use App\Services\Billing\SubscriptionManager;
use Illuminate\Http\Request;

interface BillingGateway
{
    public function name(): string;

    public function label(): string;

    public function isConfigured(): bool;

    public function supportsPortal(): bool;

    public function startCheckout(Tenant $tenant, Plan $plan, User $actor): string;

    public function portalUrl(Tenant $tenant, Subscription $subscription): ?string;

    public function cancel(Tenant $tenant, Subscription $subscription): void;

    public function verifyWebhook(Request $request): BillingWebhookEvent;

    public function handleWebhook(BillingWebhookEvent $event, SubscriptionManager $subscriptions): void;
}
