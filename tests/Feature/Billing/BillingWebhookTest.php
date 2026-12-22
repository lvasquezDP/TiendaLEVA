<?php

namespace Tests\Feature\Billing;

use App\Mail\PaymentFailedMail;
use App\Mail\PaymentReceivedMail;
use App\Mail\SubscriptionActivatedMail;
use App\Mail\SubscriptionCanceledMail;
use App\Models\BillingWebhookEvent;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\SubscriptionManager;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class BillingWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const STRIPE_SECRET = 'whsec_test_123';

    private const MP_SECRET = 'mp_webhook_secret';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        config([
            'billing.gateway' => 'stripe',
            'billing.grace_days' => 5,
            'billing.providers.stripe.secret' => 'sk_test_123',
            'billing.providers.stripe.webhook_secret' => self::STRIPE_SECRET,
            'billing.providers.mercadopago.access_token' => 'mp_test_token',
            'billing.providers.mercadopago.webhook_secret' => self::MP_SECRET,
        ]);
    }

    /**
     * @return array{0: Tenant, 1: User, 2: Plan}
     */
    private function tenantWithPlan(): array
    {
        $plan = Plan::factory()->create([
            'name' => 'Plan Básico',
            'slug' => 'basico',
            'price' => 199,
            'currency' => 'MXN',
            'interval' => 'monthly',
            'is_active' => true,
            'features' => null,
        ]);

        $tenant = Tenant::factory()->create(['name' => 'Tienda Webhook']);
        $owner = User::factory()->create(['email' => 'duena@example.test']);

        $tenant->memberships()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
        ]);

        app(TenantProvisioner::class)->provision($tenant);
        app(SubscriptionManager::class)->startTrial($tenant, $plan);

        return [$tenant, $owner, $plan];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postStripeWebhook(
        array $payload,
        ?string $secret = null,
        ?int $timestamp = null,
    ): TestResponse {
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $timestamp ??= now()->timestamp;
        $signature = hash_hmac('sha256', $timestamp.'.'.$json, $secret ?? self::STRIPE_SECRET);

        return $this->call('POST', '/webhooks/billing/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $json);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postMercadoPagoWebhook(
        array $payload,
        string $requestId = 'req-1',
        ?string $secret = null,
    ): TestResponse {
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $timestamp = (string) now()->timestamp;
        $dataId = strtolower((string) ($payload['data']['id'] ?? ''));
        $manifest = 'id:'.$dataId.';request-id:'.$requestId.';ts:'.$timestamp.';';
        $signature = hash_hmac('sha256', $manifest, $secret ?? self::MP_SECRET);

        return $this->call('POST', '/webhooks/billing/mercadopago', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_REQUEST_ID' => $requestId,
            'HTTP_X_SIGNATURE' => "ts={$timestamp},v1={$signature}",
        ], $json);
    }

    private function markActiveStripe(Tenant $tenant, Plan $plan): void
    {
        $subscription = $tenant->subscription;

        app(SubscriptionManager::class)->activateFromProvider(
            $tenant->fresh(),
            $plan,
            'stripe',
            'cus_1',
            'sub_1',
            now()->subDays(5),
            now()->addDays(25),
            'active',
        );

        $this->assertNotNull($subscription->fresh()->provider_subscription_id);
    }

    public function test_stripe_checkout_and_subscription_events_activate_and_are_idempotent(): void
    {
        [$tenant, , $plan] = $this->tenantWithPlan();
        $periodStart = now()->subMinute()->startOfSecond();
        $periodEnd = now()->addMonth()->startOfSecond();

        $checkoutPayload = [
            'id' => 'evt_checkout_1',
            'type' => 'checkout.session.completed',
            'data' => [
                'object' => [
                    'id' => 'cs_test_1',
                    'customer' => 'cus_1',
                    'subscription' => 'sub_1',
                    'client_reference_id' => (string) $tenant->id,
                    'metadata' => [
                        'tenant_id' => (string) $tenant->id,
                        'plan_id' => (string) $plan->id,
                    ],
                ],
            ],
        ];

        $this->postStripeWebhook($checkoutPayload)->assertOk()->assertJson(['received' => true]);

        $subscription = $tenant->fresh()->subscription;

        $this->assertSame('stripe', $subscription->billing_provider);
        $this->assertSame('cus_1', $subscription->provider_customer_id);
        $this->assertSame('sub_1', $subscription->provider_subscription_id);
        $this->assertSame('trialing', $subscription->status->value);

        $updatedPayload = [
            'id' => 'evt_sub_updated_1',
            'type' => 'customer.subscription.updated',
            'data' => [
                'object' => [
                    'id' => 'sub_1',
                    'customer' => 'cus_1',
                    'status' => 'active',
                    'cancel_at_period_end' => false,
                    'current_period_start' => $periodStart->timestamp,
                    'current_period_end' => $periodEnd->timestamp,
                    'metadata' => [
                        'tenant_id' => (string) $tenant->id,
                        'plan_id' => (string) $plan->id,
                    ],
                ],
            ],
        ];

        $this->postStripeWebhook($updatedPayload)->assertOk();

        $subscription = $tenant->fresh()->subscription;
        $tenant->refresh();

        $this->assertSame('active', $subscription->status->value);
        $this->assertSame('active', $subscription->provider_status);
        $this->assertSame('active', $tenant->status);
        $this->assertNull($tenant->trial_ends_at);
        $this->assertSame($periodEnd->timestamp, $subscription->current_period_end?->timestamp);
        $this->assertNotNull($subscription->last_payment_at);
        $this->assertNull($subscription->grace_ends_at);
        Mail::assertQueued(SubscriptionActivatedMail::class, 1);

        // Reposting the exact same event does not process it twice.
        $this->postStripeWebhook($updatedPayload)->assertOk();

        $this->assertSame(2, BillingWebhookEvent::query()->where('provider', 'stripe')->count());
        Mail::assertQueued(SubscriptionActivatedMail::class, 1);
        $this->assertSame($periodEnd->timestamp, $tenant->fresh()->subscription->current_period_end?->timestamp);
    }

    public function test_stripe_new_api_item_periods_and_invoice_parent_subscription_are_supported(): void
    {
        [$tenant, , $plan] = $this->tenantWithPlan();
        $periodStart = now()->subMinute()->startOfSecond();
        $periodEnd = now()->addMonth()->startOfSecond();

        $this->postStripeWebhook([
            'id' => 'evt_new_checkout_1',
            'type' => 'checkout.session.completed',
            'data' => [
                'object' => [
                    'customer' => 'cus_new',
                    'subscription' => 'sub_new',
                    'client_reference_id' => (string) $tenant->id,
                    'metadata' => [
                        'tenant_id' => (string) $tenant->id,
                        'plan_id' => (string) $plan->id,
                    ],
                ],
            ],
        ])->assertOk();

        $this->postStripeWebhook([
            'id' => 'evt_new_sub_created_1',
            'type' => 'customer.subscription.created',
            'data' => [
                'object' => [
                    'id' => 'sub_new',
                    'customer' => 'cus_new',
                    'status' => 'active',
                    'cancel_at_period_end' => false,
                    'metadata' => [
                        'tenant_id' => (string) $tenant->id,
                        'plan_id' => (string) $plan->id,
                    ],
                    'items' => [
                        'data' => [[
                            'current_period_start' => $periodStart->timestamp,
                            'current_period_end' => $periodEnd->timestamp,
                        ]],
                    ],
                ],
            ],
        ])->assertOk();

        $subscription = $tenant->fresh()->subscription;

        $this->assertSame('active', $subscription->status->value);
        $this->assertSame($periodStart->timestamp, $subscription->current_period_start?->timestamp);
        $this->assertSame($periodEnd->timestamp, $subscription->current_period_end?->timestamp);
        Mail::assertQueued(SubscriptionActivatedMail::class, 1);

        Mail::fake();
        $renewalStart = now()->startOfSecond();
        $renewalEnd = $renewalStart->copy()->addMonth();

        $this->postStripeWebhook([
            'id' => 'evt_new_invoice_paid_1',
            'type' => 'invoice.paid',
            'data' => [
                'object' => [
                    'id' => 'in_new',
                    'parent' => [
                        'subscription_details' => [
                            'subscription' => 'sub_new',
                        ],
                    ],
                    'lines' => [
                        'data' => [[
                            'period' => [
                                'start' => $renewalStart->timestamp,
                                'end' => $renewalEnd->timestamp,
                            ],
                        ]],
                    ],
                ],
            ],
        ])->assertOk();

        $renewed = $tenant->fresh()->subscription;

        $this->assertSame('active', $renewed->status->value);
        $this->assertSame($renewalEnd->timestamp, $renewed->current_period_end?->timestamp);
        Mail::assertQueued(PaymentReceivedMail::class, 1);
    }

    public function test_stripe_webhook_rejects_invalid_signatures_and_unknown_providers(): void
    {
        [$tenant] = $this->tenantWithPlan();

        $payload = [
            'id' => 'evt_bad_1',
            'type' => 'invoice.paid',
            'data' => ['object' => ['subscription' => 'sub_1']],
        ];

        $this->postStripeWebhook($payload, 'whsec_wrong')->assertStatus(400);
        $this->postStripeWebhook($payload, null, now()->subHour()->timestamp)->assertStatus(400);
        $this->post('/webhooks/billing/stripe', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], json_encode($payload))->assertStatus(400);
        $this->post('/webhooks/billing/paypal', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], json_encode($payload))->assertStatus(400);

        $this->assertSame(0, BillingWebhookEvent::query()->count());
        $this->assertSame($tenant->id, $tenant->fresh()->id);
    }

    public function test_stripe_invoice_paid_renews_and_failed_payment_starts_grace_period(): void
    {
        [$tenant, , $plan] = $this->tenantWithPlan();
        $this->markActiveStripe($tenant, $plan);
        Mail::fake();

        $newStart = now()->startOfSecond();
        $newEnd = $newStart->copy()->addMonth();

        $this->postStripeWebhook([
            'id' => 'evt_invoice_paid_1',
            'type' => 'invoice.paid',
            'data' => [
                'object' => [
                    'id' => 'in_1',
                    'subscription' => 'sub_1',
                    'lines' => [
                        'data' => [[
                            'period' => [
                                'start' => $newStart->timestamp,
                                'end' => $newEnd->timestamp,
                            ],
                        ]],
                    ],
                ],
            ],
        ])->assertOk();

        $subscription = $tenant->fresh()->subscription;

        $this->assertSame('active', $subscription->status->value);
        $this->assertSame($newEnd->timestamp, $subscription->current_period_end?->timestamp);
        Mail::assertQueued(PaymentReceivedMail::class, 1);

        $this->postStripeWebhook([
            'id' => 'evt_invoice_failed_1',
            'type' => 'invoice.payment_failed',
            'data' => [
                'object' => [
                    'id' => 'in_2',
                    'subscription' => 'sub_1',
                ],
            ],
        ])->assertOk();

        $subscription = $tenant->fresh()->subscription;

        $this->assertSame('past_due', $subscription->status->value);
        $this->assertSame('past_due', $subscription->provider_status);
        $this->assertEqualsWithDelta(now()->addDays(5)->timestamp, $subscription->grace_ends_at?->timestamp, 5);
        $this->assertSame('active', $tenant->fresh()->status);
        Mail::assertQueued(PaymentFailedMail::class, 1);

        $this->postStripeWebhook([
            'id' => 'evt_invoice_paid_2',
            'type' => 'invoice.paid',
            'data' => [
                'object' => [
                    'id' => 'in_3',
                    'subscription' => 'sub_1',
                    'lines' => [
                        'data' => [[
                            'period' => [
                                'start' => now()->timestamp,
                                'end' => now()->addMonth()->timestamp,
                            ],
                        ]],
                    ],
                ],
            ],
        ])->assertOk();

        $recovered = $tenant->fresh()->subscription;

        $this->assertSame('active', $recovered->status->value);
        $this->assertNull($recovered->grace_ends_at);
        $this->assertNull($recovered->last_payment_failed_at);
    }

    public function test_stripe_subscription_cancel_at_period_end_and_deletion(): void
    {
        [$tenant, , $plan] = $this->tenantWithPlan();
        $this->markActiveStripe($tenant, $plan);
        Mail::fake();

        $periodStart = now()->subDays(5);
        $periodEnd = now()->addDays(25);

        $this->postStripeWebhook([
            'id' => 'evt_sub_updated_cancel_1',
            'type' => 'customer.subscription.updated',
            'data' => [
                'object' => [
                    'id' => 'sub_1',
                    'customer' => 'cus_1',
                    'status' => 'active',
                    'cancel_at_period_end' => true,
                    'current_period_start' => $periodStart->timestamp,
                    'current_period_end' => $periodEnd->timestamp,
                    'metadata' => [
                        'tenant_id' => (string) $tenant->id,
                        'plan_id' => (string) $plan->id,
                    ],
                ],
            ],
        ])->assertOk();

        $subscription = $tenant->fresh()->subscription;

        $this->assertTrue($subscription->cancel_at_period_end);
        $this->assertSame('active', $subscription->status->value);

        $this->postStripeWebhook([
            'id' => 'evt_sub_deleted_1',
            'type' => 'customer.subscription.deleted',
            'data' => [
                'object' => [
                    'id' => 'sub_1',
                    'status' => 'canceled',
                ],
            ],
        ])->assertOk();

        $subscription = $tenant->fresh()->subscription;

        $this->assertSame('canceled', $subscription->status->value);
        $this->assertSame('suspended', $tenant->fresh()->status);
        $this->assertNotNull($subscription->canceled_at);
        $this->assertFalse($subscription->cancel_at_period_end);
        Mail::assertQueued(SubscriptionCanceledMail::class, 1);
    }

    public function test_mercadopago_preapproval_and_payment_webhooks_update_the_subscription(): void
    {
        [$tenant, , $plan] = $this->tenantWithPlan();
        $nextPayment = now()->addMonth()->startOfSecond()->utc()->toIso8601String();

        Http::fake([
            'https://api.mercadopago.com/preapproval/pre_1' => Http::sequence()
                ->push([
                    'id' => 'pre_1',
                    'status' => 'authorized',
                    'external_reference' => (string) $tenant->id,
                    'payer_id' => 'payer_1',
                    'next_payment_date' => $nextPayment,
                ])
                ->push([
                    'id' => 'pre_1',
                    'status' => 'authorized',
                    'external_reference' => (string) $tenant->id,
                    'payer_id' => 'payer_1',
                    'next_payment_date' => $nextPayment,
                ])
                ->push([
                    'id' => 'pre_1',
                    'status' => 'cancelled',
                    'external_reference' => (string) $tenant->id,
                    'payer_id' => 'payer_1',
                ]),
            'https://api.mercadopago.com/authorized_payments/pay_rejected' => Http::response([
                'id' => 'pay_rejected',
                'preapproval_id' => 'pre_1',
                'status' => 'rejected',
            ]),
            'https://api.mercadopago.com/authorized_payments/pay_ok' => Http::response([
                'id' => 'pay_ok',
                'preapproval_id' => 'pre_1',
                'status' => 'approved',
            ]),
        ]);

        $payload = [
            'id' => 9001,
            'type' => 'subscription_preapproval',
            'data' => ['id' => 'pre_1'],
        ];

        $this->postMercadoPagoWebhook($payload, 'req-1')->assertOk()->assertJson(['received' => true]);

        $subscription = $tenant->fresh()->subscription;

        $this->assertSame('active', $subscription->status->value);
        $this->assertSame('mercadopago', $subscription->billing_provider);
        $this->assertSame('payer_1', $subscription->provider_customer_id);
        $this->assertSame('pre_1', $subscription->provider_subscription_id);
        $this->assertSame('authorized', $subscription->provider_status);
        $this->assertSame($plan->id, $subscription->plan_id);
        $this->assertSame('active', $tenant->fresh()->status);
        $this->assertNotNull($subscription->current_period_end);
        Mail::assertQueued(SubscriptionActivatedMail::class, 1);

        // Duplicate notification id is acknowledged without fetching MercadoPago again.
        $this->postMercadoPagoWebhook($payload, 'req-1')->assertOk();
        Http::assertSentCount(1);
        Mail::assertQueued(SubscriptionActivatedMail::class, 1);

        // A rejected recurring payment puts the subscription past due with grace.
        $this->postMercadoPagoWebhook([
            'id' => 9002,
            'type' => 'subscription_authorized_payment',
            'data' => ['id' => 'pay_rejected'],
        ], 'req-2')->assertOk();

        $subscription = $tenant->fresh()->subscription;

        $this->assertSame('past_due', $subscription->status->value);
        $this->assertNotNull($subscription->grace_ends_at);
        $this->assertSame('active', $tenant->fresh()->status);
        Mail::assertQueued(PaymentFailedMail::class, 1);

        // An approved payment reactivates it.
        $this->postMercadoPagoWebhook([
            'id' => 9003,
            'type' => 'subscription_authorized_payment',
            'data' => ['id' => 'pay_ok'],
        ], 'req-3')->assertOk();

        $this->assertSame('active', $tenant->fresh()->subscription->status->value);
        $this->assertNull($tenant->fresh()->subscription->grace_ends_at);

        // Cancelling the preapproval cancels the local subscription and suspends the tenant.
        $this->postMercadoPagoWebhook([
            'id' => 9004,
            'type' => 'subscription_preapproval',
            'data' => ['id' => 'pre_1'],
        ], 'req-4')->assertOk();

        $subscription = $tenant->fresh()->subscription;

        $this->assertSame('canceled', $subscription->status->value);
        $this->assertSame('suspended', $tenant->fresh()->status);
        Mail::assertQueued(SubscriptionCanceledMail::class, 1);
    }

    public function test_mercadopago_webhook_rejects_invalid_signature(): void
    {
        [$tenant] = $this->tenantWithPlan();

        $payload = [
            'id' => 9100,
            'type' => 'subscription_preapproval',
            'data' => ['id' => 'pre_1'],
        ];

        $this->postMercadoPagoWebhook($payload, 'req-1', 'wrong_secret')->assertStatus(400);
        $this->assertSame(0, BillingWebhookEvent::query()->count());
        $this->assertNull($tenant->fresh()->subscription->provider_subscription_id);
    }
}
