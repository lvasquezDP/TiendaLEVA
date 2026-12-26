<?php

namespace Tests\Feature\Billing;

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\SubscriptionManager;
use App\Services\Tenancy\TenantProvisioner;
use App\Support\TenantUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BillingCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private Plan $plan;

    private Tenant $tenant;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->plan = Plan::factory()->create([
            'name' => 'Plan Básico',
            'slug' => 'basico',
            'price' => 199,
            'currency' => 'MXN',
            'interval' => 'monthly',
            'stripe_price_id' => 'price_123',
            'is_active' => true,
            'features' => null,
        ]);

        $this->tenant = Tenant::factory()->create([
            'name' => 'Tienda Demo',
            'currency' => 'MXN',
        ]);
        $this->owner = User::factory()->create();

        $this->tenant->memberships()->create([
            'user_id' => $this->owner->id,
            'role' => 'owner',
        ]);

        app(TenantProvisioner::class)->provision($this->tenant);
        app(SubscriptionManager::class)->startTrial($this->tenant, $this->plan);
    }

    private function configureStripe(): void
    {
        config([
            'billing.gateway' => 'stripe',
            'billing.providers.stripe.secret' => 'sk_test_123',
            'billing.providers.stripe.webhook_secret' => 'whsec_test_123',
        ]);
    }

    private function configureMercadoPago(): void
    {
        config([
            'billing.gateway' => 'mercadopago',
            'billing.providers.mercadopago.access_token' => 'mp_test_token',
            'billing.providers.mercadopago.webhook_secret' => 'mp_webhook_secret',
            'billing.providers.mercadopago.sandbox' => false,
            'billing.providers.mercadopago.back_url' => null,
        ]);
    }

    public function test_only_the_owner_or_a_platform_admin_can_manage_billing(): void
    {
        $admin = User::factory()->create();
        $cashier = User::factory()->create();
        $outsider = User::factory()->create();

        $this->tenant->memberships()->create(['user_id' => $admin->id, 'role' => 'admin']);
        $this->tenant->memberships()->create(['user_id' => $cashier->id, 'role' => 'cashier']);

        foreach ([$admin, $cashier, $outsider] as $user) {
            $this->actingAs($user)
                ->post(route('billing.checkout', $this->tenant))
                ->assertForbidden();
            $this->actingAs($user)
                ->post(route('billing.portal', $this->tenant))
                ->assertForbidden();
            $this->actingAs($user)
                ->post(route('billing.cancel', $this->tenant))
                ->assertForbidden();
        }

        // The platform admin passes authorization and receives the manual-mode message instead of a 403.
        $platformAdmin = User::factory()->create(['is_platform_admin' => true]);
        $this->actingAs($platformAdmin)
            ->post(route('billing.checkout', $this->tenant))
            ->assertRedirect()
            ->assertSessionHas('error');

        // A member of another tenant without a role is forbidden too.
        $otherTenant = Tenant::factory()->create();
        $otherTenant->memberships()->create(['user_id' => $outsider->id, 'role' => 'owner']);
        $this->actingAs($outsider)
            ->post(route('billing.checkout', $this->tenant))
            ->assertForbidden();
    }

    public function test_dashboard_shares_subscription_plan_usage_and_billing_actions(): void
    {
        $this->plan->update([
            'max_products' => 2,
            'max_pos_devices' => 1,
            'features' => array_keys(Plan::FEATURES),
        ]);

        $this->tenant->products()->create([
            'name' => 'Producto Uno',
            'sku' => 'SKU-1',
            'unit' => 'unit',
            'price' => 10,
            'cost' => 5,
            'track_stock' => false,
            'is_active' => true,
        ]);

        $this->actingAs($this->owner)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('tenants.0.id', $this->tenant->id)
                ->where('tenants.0.plan.name', 'Plan Básico')
                ->where('tenants.0.plan.price', '199.00')
                ->where('tenants.0.plan.currency', 'MXN')
                ->where('tenants.0.usage.max_products.used', 1)
                ->where('tenants.0.usage.max_products.limit', 2)
                ->where('tenants.0.usage.max_pos_devices.used', 0)
                ->where('tenants.0.usage.max_pos_devices.limit', 1)
                ->where('tenants.0.billing.active_provider', null)
                ->where('tenants.0.billing.configured', false)
                ->where('tenants.0.billing.can_manage', true)
                ->where('tenants.0.billing.can_checkout', false)
                ->where('tenants.0.billing.can_portal', false)
                ->where('tenants.0.billing.can_cancel', false));

        $this->actingAs($this->owner)
            ->post(route('billing.checkout', $this->tenant))
            ->assertRedirect()
            ->assertSessionHas('error');

        // Non-owners cannot unlock the central dashboard even on a multi-store plan.
        $cashier = User::factory()->create();
        $this->tenant->memberships()->create(['user_id' => $cashier->id, 'role' => 'cashier']);

        $this->actingAs($cashier)
            ->get('/dashboard')
            ->assertRedirect(TenantUrl::app($this->tenant));

        $this->actingAs($cashier)
            ->post(route('billing.checkout', $this->tenant))
            ->assertForbidden();
    }

    public function test_stripe_checkout_redirects_to_the_hosted_session(): void
    {
        $this->configureStripe();

        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_test_123',
                'url' => 'https://checkout.stripe.com/c/pay/cs_test_123',
            ]),
        ]);

        $this->actingAs($this->owner)
            ->post(route('billing.checkout', $this->tenant))
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_123');

        Http::assertSent(function (ClientRequest $request): bool {
            $data = $request->data();

            return $request->url() === 'https://api.stripe.com/v1/checkout/sessions'
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Bearer sk_test_123')
                && ($data['mode'] ?? null) === 'subscription'
                && ($data['line_items'][0]['price'] ?? null) === 'price_123'
                && ($data['line_items'][0]['quantity'] ?? null) === 1
                && ($data['client_reference_id'] ?? null) === (string) $this->tenant->id
                && ($data['customer_email'] ?? null) === $this->owner->email
                && ($data['success_url'] ?? null) === TenantUrl::subscription($this->tenant, ['billing' => 'success'])
                && ($data['cancel_url'] ?? null) === TenantUrl::subscription($this->tenant, ['billing' => 'cancelled'])
                && ($data['metadata']['tenant_id'] ?? null) === (string) $this->tenant->id
                && ($data['metadata']['plan_id'] ?? null) === (string) $this->plan->id
                && ($data['subscription_data']['metadata']['plan_id'] ?? null) === (string) $this->plan->id;
        });

        // Missing Stripe price id is rejected with a friendly Spanish error.
        $this->plan->update(['stripe_price_id' => null]);

        $this->actingAs($this->owner)
            ->post(route('billing.checkout', $this->tenant))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertNull($this->tenant->fresh()->subscription->billing_provider);
    }

    public function test_stripe_portal_and_cancel_at_period_end(): void
    {
        $this->configureStripe();
        $this->plan->update(['features' => array_keys(Plan::FEATURES)]);
        $this->markSubscriptionAsActive('stripe', 'cus_123', 'sub_123');

        Http::fake([
            'https://api.stripe.com/v1/billing_portal/sessions' => Http::response([
                'url' => 'https://billing.stripe.com/p/session/test',
            ]),
            'https://api.stripe.com/v1/subscriptions/sub_123' => Http::response([
                'id' => 'sub_123',
                'cancel_at_period_end' => true,
            ]),
        ]);

        $this->actingAs($this->owner)
            ->post(route('billing.portal', $this->tenant))
            ->assertRedirect('https://billing.stripe.com/p/session/test');

        Http::assertSent(function (ClientRequest $request): bool {
            $data = $request->data();

            return $request->url() === 'https://api.stripe.com/v1/billing_portal/sessions'
                && ($data['customer'] ?? null) === 'cus_123'
                && ($data['return_url'] ?? null) === route('dashboard', ['billing' => 'portal']);
        });

        $this->actingAs($this->owner)
            ->post(route('billing.cancel', $this->tenant))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue($this->tenant->fresh()->subscription->cancel_at_period_end);

        Http::assertSent(function (ClientRequest $request): bool {
            $data = $request->data();

            return $request->url() === 'https://api.stripe.com/v1/subscriptions/sub_123'
                && $request->method() === 'POST'
                && ($data['cancel_at_period_end'] ?? null) === 'true';
        });

        // Cancelling again reports the already scheduled cancellation without calling Stripe again.
        $this->actingAs($this->owner)
            ->post(route('billing.cancel', $this->tenant))
            ->assertRedirect()
            ->assertSessionHas('error');

        // Dashboard actions reflect the active Stripe subscription.
        $this->tenant->refresh()->load('subscription');
        $this->actingAs($this->owner)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenants.0.billing.active_provider', 'Stripe')
                ->where('tenants.0.billing.configured', true)
                ->where('tenants.0.billing.can_checkout', false)
                ->where('tenants.0.billing.can_portal', true)
                ->where('tenants.0.billing.can_cancel', false));
    }

    public function test_mercadopago_checkout_and_cancel_flows(): void
    {
        $this->configureMercadoPago();

        Http::fake([
            'https://api.mercadopago.com/preapproval' => Http::response([
                'id' => 'pre_123',
                'status' => 'pending',
                'init_point' => 'https://www.mercadopago.com.mx/subscriptions/checkout?preapproval_id=pre_123',
                'sandbox_init_point' => 'https://sandbox.mercadopago.com.mx/subscriptions/checkout?preapproval_id=pre_123',
            ]),
        ]);

        $this->actingAs($this->owner)
            ->post(route('billing.checkout', $this->tenant))
            ->assertRedirect('https://www.mercadopago.com.mx/subscriptions/checkout?preapproval_id=pre_123');

        Http::assertSent(function (ClientRequest $request): bool {
            $data = $request->data();

            return $request->url() === 'https://api.mercadopago.com/preapproval'
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Bearer mp_test_token')
                && ($data['external_reference'] ?? null) === (string) $this->tenant->id
                && ($data['payer_email'] ?? null) === $this->owner->email
                && ($data['back_url'] ?? null) === TenantUrl::subscription($this->tenant, ['billing' => 'success'])
                && ($data['auto_recurring']['frequency'] ?? null) === 1
                && ($data['auto_recurring']['frequency_type'] ?? null) === 'months'
                && (float) ($data['auto_recurring']['transaction_amount'] ?? 0) === 199.0
                && ($data['auto_recurring']['currency_id'] ?? null) === 'MXN';
        });

        $this->markSubscriptionAsActive('mercadopago', 'payer_123', 'pre_123');

        Http::fake([
            'https://api.mercadopago.com/preapproval/pre_123' => Http::response([
                'id' => 'pre_123',
                'status' => 'cancelled',
            ]),
        ]);

        $this->actingAs($this->owner)
            ->post(route('billing.cancel', $this->tenant))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue($this->tenant->fresh()->subscription->cancel_at_period_end);

        Http::assertSent(function (ClientRequest $request): bool {
            $data = $request->data();

            return $request->url() === 'https://api.mercadopago.com/preapproval/pre_123'
                && $request->method() === 'PUT'
                && ($data['status'] ?? null) === 'cancelled';
        });

        // MercadoPago has no hosted billing portal.
        $this->actingAs($this->owner)
            ->post(route('billing.portal', $this->tenant))
            ->assertRedirect()
            ->assertSessionHas('error');
    }

    public function test_mercadopago_checkout_uses_configured_https_back_url(): void
    {
        $this->configureMercadoPago();
        config(['billing.providers.mercadopago.back_url' => 'https://tienda.example.test/dashboard?billing=success']);

        Http::fake([
            'https://api.mercadopago.com/preapproval' => Http::response([
                'id' => 'pre_https',
                'status' => 'pending',
                'init_point' => 'https://www.mercadopago.com.mx/subscriptions/checkout?preapproval_id=pre_https',
            ]),
        ]);

        $this->actingAs($this->owner)
            ->post(route('billing.checkout', $this->tenant))
            ->assertRedirect('https://www.mercadopago.com.mx/subscriptions/checkout?preapproval_id=pre_https');

        Http::assertSent(fn (ClientRequest $request): bool => ($request->data()['back_url'] ?? null) === 'https://tienda.example.test/dashboard?billing=success');
    }

    public function test_mercadopago_sandbox_falls_back_to_init_point_when_sandbox_url_is_missing(): void
    {
        $this->configureMercadoPago();
        config([
            'billing.providers.mercadopago.sandbox' => true,
            'billing.providers.mercadopago.back_url' => 'https://tienda.example.test/dashboard?billing=success',
        ]);

        Http::fake([
            'https://api.mercadopago.com/preapproval' => Http::response([
                'id' => 'pre_sandbox',
                'status' => 'pending',
                'init_point' => 'https://www.mercadopago.com.mx/subscriptions/checkout?preapproval_id=pre_sandbox',
            ]),
        ]);

        $this->actingAs($this->owner)
            ->post(route('billing.checkout', $this->tenant))
            ->assertRedirect('https://www.mercadopago.com.mx/subscriptions/checkout?preapproval_id=pre_sandbox');
    }

    public function test_mercadopago_checkout_rejects_free_plans(): void
    {
        $this->configureMercadoPago();
        $this->plan->update(['price' => 0]);

        Http::fake();

        $this->actingAs($this->owner)
            ->post(route('billing.checkout', $this->tenant))
            ->assertRedirect()
            ->assertSessionHas('error');

        Http::assertNothingSent();
    }

    private function markSubscriptionAsActive(string $provider, string $customerId, string $subscriptionId): void
    {
        $this->tenant->forceFill([
            'status' => 'active',
            'trial_ends_at' => null,
        ])->save();

        $this->tenant->subscription->update([
            'status' => SubscriptionStatus::Active,
            'billing_provider' => $provider,
            'provider_customer_id' => $customerId,
            'provider_subscription_id' => $subscriptionId,
            'provider_status' => 'active',
            'cancel_at_period_end' => false,
            'grace_ends_at' => null,
            'last_payment_at' => now(),
            'current_period_start' => now()->subDays(5),
            'current_period_end' => now()->addDays(25),
        ]);
    }
}
