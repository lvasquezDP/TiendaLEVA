<?php

namespace Tests\Feature\Billing;

use App\Enums\SubscriptionStatus;
use App\Exceptions\PlanLimitException;
use App\Filament\Resources\Tenants\Pages\EditTenant;
use App\Models\Plan;
use App\Models\SeedCatalogItem;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\PlanAccess;
use App\Services\Billing\SubscriptionManager;
use App\Services\Catalog\InitialCatalogService;
use App\Services\Tenancy\TenantProvisioner;
use App\Support\TenantUrl;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use Tests\TestCase;

class PackageExperienceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function packageOnePlan(array $overrides = []): Plan
    {
        return Plan::factory()->create(array_merge([
            'name' => 'Paquete 1',
            'slug' => 'basico',
            'is_active' => true,
            'max_employees' => 1,
            'max_pos_devices' => 1,
            'max_warehouses' => 1,
            'max_branches' => 1,
            'max_products' => 5000,
            'max_suppliers' => null,
            'features' => ['supplier_documents', 'support_chat'],
        ], $overrides));
    }

    private function packageTwoPlan(array $overrides = []): Plan
    {
        return Plan::factory()->create(array_merge([
            'name' => 'Paquete 2',
            'slug' => 'paquete-2',
            'is_active' => true,
            'max_employees' => 4,
            'max_pos_devices' => 3,
            'max_warehouses' => 2,
            'max_branches' => 2,
            'max_products' => null,
            'max_suppliers' => null,
            'features' => array_keys(Plan::FEATURES),
        ], $overrides));
    }

    /**
     * @return array{0: Tenant, 1: User}
     */
    private function makeTenant(Plan $plan, string $role = 'owner', array $tenantAttributes = []): array
    {
        $tenant = Tenant::factory()->create($tenantAttributes);
        $user = User::factory()->create();

        $tenant->memberships()->create([
            'user_id' => $user->id,
            'role' => $role,
        ]);

        app(TenantProvisioner::class)->provision($tenant);
        app(SubscriptionManager::class)->startTrial($tenant, $plan);

        return [$tenant->fresh(), $user];
    }

    public function test_package_one_seeder_matrix_and_legacy_features_do_not_gain_new_modules(): void
    {
        Mail::fake();

        $this->seed(DatabaseSeeder::class);

        $basico = Plan::query()->where('slug', 'basico')->firstOrFail();
        $this->assertSame('Paquete 1', $basico->name);
        $this->assertSame(1, $basico->max_employees);
        $this->assertSame(1, $basico->max_pos_devices);
        $this->assertSame(1, $basico->max_warehouses);
        $this->assertSame(1, $basico->max_branches);
        $this->assertSame(5000, $basico->max_products);
        $this->assertNull($basico->max_suppliers);
        $this->assertSame(['supplier_documents', 'support_chat'], $basico->enabledFeatures());
        $this->assertFalse($basico->hasFeature('multi_store'));
        $this->assertFalse($basico->hasFeature('locations'));
        $this->assertFalse($basico->hasFeature('advanced_reports'));
        $this->assertFalse($basico->hasFeature('scheduled_reports'));

        $packageTwo = Plan::query()->where('slug', 'paquete-2')->firstOrFail();
        $this->assertSame(4, $packageTwo->max_employees);
        $this->assertSame(3, $packageTwo->max_pos_devices);
        $this->assertSame(2, $packageTwo->max_warehouses);
        $this->assertSame(2, $packageTwo->max_branches);
        $this->assertNull($packageTwo->max_products);
        $this->assertNull($packageTwo->max_suppliers);
        $this->assertSame(array_keys(Plan::FEATURES), $packageTwo->enabledFeatures());
        $this->assertSame('0.00', $packageTwo->price);

        $legacy = Plan::factory()->create(['features' => null]);
        $this->assertSame(Plan::LEGACY_FEATURES, $legacy->enabledFeatures());
        $this->assertFalse($legacy->hasFeature('multi_store'));
        $this->assertFalse($legacy->hasFeature('locations'));
    }

    public function test_plan_access_resolves_override_above_below_unlimited_and_reset_with_tenant_isolation(): void
    {
        $plan = $this->packageOnePlan(['max_products' => 2]);
        [$tenantA, $ownerA] = $this->makeTenant($plan, 'owner', ['slug' => 'tienda-a']);
        [$tenantB] = $this->makeTenant($plan, 'owner', ['slug' => 'tienda-b']);

        $planAccess = app(PlanAccess::class);

        $tenantA->forceFill([
            'limit_overrides' => [
                'max_products' => [
                    'value' => 5,
                    'reason' => 'Regalo de lanzamiento',
                    'updated_by_id' => 99,
                    'updated_by_name' => 'Luis',
                    'updated_at' => '2026-12-26T10:00:00+00:00',
                ],
            ],
        ])->save();

        $this->assertSame(5, $planAccess->limit($tenantA->fresh(), 'max_products'));
        $this->assertSame(2, $planAccess->limit($tenantB->fresh(), 'max_products'));
        $this->assertSame(5, $planAccess->usageSummary($tenantA->fresh())['max_products']['limit']);
        $this->assertSame(2, $planAccess->usageSummary($tenantB->fresh())['max_products']['limit']);

        // 4 existing + 1 new fits the raised override, but not tenant B's plan limit.
        $planAccess->ensureWithinLimit($tenantA->fresh(), 'max_products', 4);
        $planAccess->ensureWithinLimit($tenantA->fresh(), 'max_products', 4, 1);

        try {
            $planAccess->ensureWithinLimit($tenantB->fresh(), 'max_products', 2);
            $this->fail('Se esperaba PlanLimitException para la tienda sin override.');
        } catch (PlanLimitException $exception) {
            $this->assertStringContainsString('2', $exception->getMessage());
        }

        // Lowering an override never deletes existing products; only blocks new creations.
        foreach (['SKU-1', 'SKU-2', 'SKU-3', 'SKU-4'] as $sku) {
            $tenantA->products()->create([
                'name' => $sku,
                'sku' => $sku,
                'unit' => 'unit',
                'price' => 10,
                'cost' => 5,
                'track_stock' => false,
                'is_active' => true,
            ]);
        }

        $tenantA->forceFill([
            'limit_overrides' => [
                'max_products' => [
                    'value' => 1,
                    'reason' => 'Ajuste temporal',
                    'updated_by_id' => 99,
                    'updated_by_name' => 'Luis',
                    'updated_at' => '2026-12-26T11:00:00+00:00',
                ],
            ],
        ])->save();
        $tenantA->refresh();

        $this->assertSame(4, $tenantA->products()->count());
        $this->assertSame(1, $planAccess->limit($tenantA, 'max_products'));

        try {
            $planAccess->ensureWithinLimit($tenantA, 'max_products', 4);
            $this->fail('Se esperaba PlanLimitException con el override más bajo.');
        } catch (PlanLimitException $exception) {
            $this->assertStringContainsString('Productos', $exception->getMessage());
        }

        // Null means unlimited as an explicit override.
        $tenantA->forceFill([
            'limit_overrides' => [
                'max_products' => [
                    'value' => null,
                    'reason' => 'Ilimitado por convenio',
                    'updated_by_id' => 99,
                    'updated_by_name' => 'Luis',
                    'updated_at' => '2026-12-26T12:00:00+00:00',
                ],
            ],
        ])->save();
        $tenantA->refresh();
        $this->assertNull($planAccess->limit($tenantA, 'max_products'));
        $planAccess->ensureWithinLimit($tenantA, 'max_products', 5000, 100);

        // Removing the override returns to the plan limit.
        $tenantA->forceFill(['limit_overrides' => null])->save();
        $tenantA->refresh();
        $this->assertSame(2, $planAccess->limit($tenantA, 'max_products'));
        $this->assertSame(4, $tenantA->products()->count());

        // The tenant feature map is not accidentally reopened by an override.
        $this->assertFalse($planAccess->hasFeature($tenantA, 'locations'));
        $this->assertFalse($planAccess->hasFeature($tenantA, 'multi_store'));
        $this->assertTrue($planAccess->hasFeature($tenantA, 'support_chat'));
    }

    public function test_platform_admin_manages_tenant_limit_overrides_with_audit_and_can_return_to_plan_value(): void
    {
        $plan = $this->packageOnePlan();
        [$tenant] = $this->makeTenant($plan);
        $admin = User::factory()->create(['name' => 'Admin Luis', 'is_platform_admin' => true]);

        Livewire::actingAs($admin)
            ->test(EditTenant::class, ['record' => $tenant->getRouteKey()])
            ->set('data.limit_overrides_form.max_pos_devices.enabled', true)
            ->set('data.limit_overrides_form.max_pos_devices.value', '3')
            ->set('data.limit_overrides_form.max_pos_devices.reason', 'Terminal extra de regalo')
            ->call('save')
            ->assertHasNoFormErrors();

        $tenant->refresh();
        $override = $tenant->limit_overrides['max_pos_devices'] ?? null;

        $this->assertNotNull($override);
        $this->assertSame(3, $override['value']);
        $this->assertSame('Terminal extra de regalo', $override['reason']);
        $this->assertSame($admin->id, $override['updated_by_id']);
        $this->assertSame('Admin Luis', $override['updated_by_name']);
        $this->assertNotEmpty($override['updated_at']);
        $this->assertSame(3, app(PlanAccess::class)->limit($tenant, 'max_pos_devices'));

        // Turning the override off returns to the plan value and removes the audit entry.
        Livewire::actingAs($admin)
            ->test(EditTenant::class, ['record' => $tenant->getRouteKey()])
            ->set('data.limit_overrides_form.max_pos_devices.enabled', false)
            ->call('save')
            ->assertHasNoFormErrors();

        $tenant->refresh();
        $this->assertNull($tenant->limit_overrides['max_pos_devices'] ?? null);
        $this->assertSame(1, app(PlanAccess::class)->limit($tenant, 'max_pos_devices'));
    }

    public function test_dashboard_gating_redirects_package_one_and_guest_employees_but_allows_multi_store_or_platform_admin(): void
    {
        $packageOne = $this->packageOnePlan();
        $packageTwo = $this->packageTwoPlan(['slug' => 'paquete-2', 'features' => array_keys(Plan::FEATURES)]);

        [$tenantOne, $ownerOne] = $this->makeTenant($packageOne, 'owner', ['slug' => 'tienda-uno']);
        $cashier = User::factory()->create();
        $tenantOne->memberships()->create(['user_id' => $cashier->id, 'role' => 'cashier']);

        [$tenantTwo, $ownerTwo] = $this->makeTenant($packageTwo, 'owner', ['slug' => 'tienda-dos']);

        $this->actingAs($ownerOne)->get('/dashboard')->assertRedirect(TenantUrl::app($tenantOne));
        $this->actingAs($cashier)->get('/dashboard')->assertRedirect(TenantUrl::app($tenantOne));

        // A cashier invited to a multi-store tenant still does not unlock the central dashboard.
        $cashierTwo = User::factory()->create();
        $tenantTwo->memberships()->create(['user_id' => $cashierTwo->id, 'role' => 'cashier']);
        $this->actingAs($cashierTwo)->get('/dashboard')->assertRedirect(TenantUrl::app($tenantTwo));

        $this->actingAs($ownerTwo)->get('/dashboard')->assertOk();

        // Owner with both packages: multi_store on any owned store unlocks the dashboard.
        $tenantTwo->memberships()->create(['user_id' => $ownerOne->id, 'role' => 'owner']);
        $this->actingAs($ownerOne)->get('/dashboard')->assertOk();

        $platformAdmin = User::factory()->create(['is_platform_admin' => true]);
        $this->actingAs($platformAdmin)->get('/dashboard')->assertOk();

        // A user without stores keeps access to the empty central dashboard (no redirect loop).
        $noStore = User::factory()->create();
        $this->actingAs($noStore)->get('/dashboard')->assertOk();

        // Suspended package-one store redirects to its subscription page, never /app 404.
        [$suspendedTenant, $suspendedOwner] = $this->makeTenant($packageOne, 'owner', ['slug' => 'tienda-pausada']);
        $suspendedTenant->forceFill(['status' => 'suspended'])->save();
        $suspendedTenant->refresh();
        $this->actingAs($suspendedOwner)->get('/dashboard')->assertRedirect(TenantUrl::subscription($suspendedTenant));
    }

    public function test_login_and_email_verification_land_in_the_tenant_app_and_suspended_store_goes_to_subscription(): void
    {
        $plan = $this->packageOnePlan();
        [$tenant, $owner] = $this->makeTenant($plan, 'owner', ['slug' => 'mi-tienda']);
        $owner->forceFill(['email_verified_at' => null])->save();

        $login = $this->post('/login', [
            'email' => $owner->email,
            'password' => 'password',
        ]);

        $this->assertTenantHandoff($login, $tenant, TenantUrl::app($tenant));

        // The login's tenant app is reachable on its subdomain.
        $this->actingAs($owner)
            ->get('http://mi-tienda.localhost/app')
            ->assertOk();

        Event::fake();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $owner->id, 'hash' => sha1($owner->email)],
        );

        $verification = $this->actingAs($owner)
            ->get($verificationUrl);

        $this->assertTenantHandoff($verification, $tenant, TenantUrl::app($tenant).'?verified=1');

        // A suspended store sends its owner to the internal subscription page.
        $tenant->forceFill(['status' => 'suspended'])->save();
        $tenant->subscription->update(['status' => SubscriptionStatus::Suspended]);
        auth()->logout();

        $suspendedLogin = $this->post('/login', [
            'email' => $owner->email,
            'password' => 'password',
        ]);

        $this->assertTenantHandoff($suspendedLogin, $tenant->fresh(), TenantUrl::subscription($tenant->fresh()));
    }

    public function test_package_one_blocks_locations_and_advanced_or_scheduled_reports_by_direct_url(): void
    {
        $packageOne = $this->packageOnePlan();
        $packageTwo = $this->packageTwoPlan();

        [$tenantOne, $ownerOne] = $this->makeTenant($packageOne, 'owner', ['slug' => 'uno']);
        [$tenantTwo, $ownerTwo] = $this->makeTenant($packageTwo, 'owner', ['slug' => 'dos']);

        $this->actingAs($ownerOne)->withHeader('X-Tenant', $tenantOne->slug);

        $this->get('/app/locations')->assertForbidden();
        $this->post('/app/branches', ['name' => 'Sucursal extra', 'is_active' => true])->assertForbidden();
        $this->post('/app/warehouses', [
            'branch_id' => $tenantOne->branches()->firstOrFail()->id,
            'name' => 'Bodega extra',
            'is_default' => false,
        ])->assertForbidden();
        $this->get('/app/reports/export/summary')->assertForbidden();
        $this->get('/app/reports/schedule')->assertForbidden();
        $this->get('/app/support')->assertOk();
        $this->get('/app/supplier-documents')->assertOk();

        $this->get('/app/reports')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/reports/index')
                ->where('advancedEnabled', false)
                ->where('report.inventory.rows', [])
                ->where('report.purchases.rows', [])
                ->where('tenantFeatures.locations', false)
                ->where('tenantFeatures.multi_store', false)
                ->where('tenantFeatures.advanced_reports', false)
                ->where('tenantFeatures.scheduled_reports', false)
                ->where('tenantFeatures.support_chat', true)
                ->where('tenantFeatures.supplier_documents', true));

        $this->get('/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/dashboard')
                ->where('tenantFeatures.locations', false));

        $this->get('/app/locations')->assertForbidden();

        $this->actingAs($ownerTwo)->withHeader('X-Tenant', $tenantTwo->slug);
        $this->get('/app/locations')->assertOk();
        $this->get('/app/reports')->assertOk()->assertInertia(fn (Assert $page) => $page->where('advancedEnabled', true));
        $this->get('/app/reports/export/summary')->assertOk();
        $this->get('/app/reports/schedule')->assertOk();
    }

    public function test_subscription_page_is_owner_only_shows_usage_and_is_reachable_when_suspended(): void
    {
        $plan = $this->packageOnePlan();
        [$tenant, $owner] = $this->makeTenant($plan, 'owner', ['slug' => 'suscrita']);

        $admin = User::factory()->create();
        $cashier = User::factory()->create();
        $warehouse = User::factory()->create();
        $tenant->memberships()->create(['user_id' => $admin->id, 'role' => 'admin']);
        $tenant->memberships()->create(['user_id' => $cashier->id, 'role' => 'cashier']);
        $tenant->memberships()->create(['user_id' => $warehouse->id, 'role' => 'warehouse']);

        $this->actingAs($owner)->withHeader('X-Tenant', $tenant->slug)
            ->get('/app/suscripcion')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/subscription')
                ->where('plan.name', 'Paquete 1')
                ->where('subscription.status', 'trialing')
                ->where('usage.max_employees.limit', 1)
                ->where('usage.max_pos_devices.limit', 1)
                ->where('usage.max_products.limit', 5000)
                ->where('usage.max_suppliers.limit', null)
                ->where('billing.manual', true)
                ->where('billing.configured', false)
                ->where('billing.can_cancel', true));

        foreach ([$admin, $cashier, $warehouse] as $member) {
            $this->actingAs($member)->withHeader('X-Tenant', $tenant->slug)
                ->get('/app/suscripcion')
                ->assertForbidden();
        }

        $outsider = User::factory()->create();
        $this->actingAs($outsider)->withHeader('X-Tenant', $tenant->slug)
            ->get('/app/suscripcion')
            ->assertForbidden();

        $platformAdmin = User::factory()->create(['is_platform_admin' => true]);
        $this->actingAs($platformAdmin)->withHeader('X-Tenant', $tenant->slug)
            ->get('/app/suscripcion')
            ->assertOk();

        // Suspended tenants can still resolve and render the subscription page on their domain.
        $tenant->forceFill(['status' => 'suspended'])->save();
        $tenant->subscription->update(['status' => SubscriptionStatus::Suspended]);

        $this->actingAs($owner)
            ->get('http://suscrita.localhost/app/suscripcion')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('tenantStatus', 'suspended'));

        $this->actingAs($owner)
            ->get('http://suscrita.localhost/app')
            ->assertNotFound();
    }

    public function test_manual_cancel_marks_cancel_at_period_end_and_scheduler_suspends_at_period_end(): void
    {
        Carbon::setTestNow('2026-12-26 10:00:00');
        Mail::fake();
        config(['billing.gateway' => 'manual']);

        $plan = $this->packageOnePlan();
        [$tenant, $owner] = $this->makeTenant($plan, 'owner', ['slug' => 'manual']);

        $subscription = app(SubscriptionManager::class)->activate($tenant, $plan);
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $periodEnd = $subscription->current_period_end->copy();

        $this->actingAs($owner)
            ->withHeader('X-Tenant', $tenant->slug)
            ->post(route('billing.cancel', $tenant))
            ->assertRedirect()
            ->assertSessionHas('success');

        $subscription->refresh();
        $this->assertTrue($subscription->cancel_at_period_end);
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);

        // Still active before period end.
        $before = app(SubscriptionManager::class)->processScheduledBilling($periodEnd->copy()->subMinute());
        $this->assertSame(0, $before['canceled']);
        $this->assertSame(SubscriptionStatus::Active, $tenant->fresh()->subscription->status);

        $after = app(SubscriptionManager::class)->processScheduledBilling($periodEnd->copy()->addMinute());
        $this->assertSame(1, $after['canceled']);
        $this->assertSame(SubscriptionStatus::Canceled, $tenant->fresh()->subscription->status);
        $this->assertSame('suspended', $tenant->fresh()->status);
        $this->assertFalse($tenant->fresh()->subscription->cancel_at_period_end);

        // Owner can still reach the subscription page of the suspended store.
        $this->actingAs($owner)
            ->get('http://manual.localhost/app/suscripcion')
            ->assertOk();

        // Cancelling again is rejected gracefully.
        $this->actingAs($owner)
            ->post(route('billing.cancel', $tenant))
            ->assertSessionHas('error');
    }

    public function test_stripe_portal_callback_returns_to_app_subscription_for_package_one(): void
    {
        Mail::fake();
        config([
            'billing.gateway' => 'stripe',
            'billing.providers.stripe.secret' => 'sk_test_123',
            'billing.providers.stripe.webhook_secret' => 'whsec_test_123',
        ]);

        $plan = $this->packageOnePlan();
        [$tenant, $owner] = $this->makeTenant($plan, 'owner', ['slug' => 'portal']);

        $tenant->forceFill(['status' => 'active'])->save();
        $tenant->subscription->update([
            'status' => SubscriptionStatus::Active,
            'billing_provider' => 'stripe',
            'provider_customer_id' => 'cus_123',
            'provider_subscription_id' => 'sub_123',
            'current_period_end' => now()->addMonth(),
        ]);

        Http::fake([
            'https://api.stripe.com/v1/billing_portal/sessions' => Http::response([
                'url' => 'https://billing.stripe.com/p/session/test',
            ]),
        ]);

        $this->actingAs($owner)
            ->post(route('billing.portal', $tenant))
            ->assertRedirect('https://billing.stripe.com/p/session/test');

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://api.stripe.com/v1/billing_portal/sessions'
            && ($request->data()['return_url'] ?? null) === TenantUrl::subscription($tenant, ['billing' => 'portal'])
        );
    }

    public function test_package_one_initial_catalog_import_of_2000_products_fits_max_products_limit(): void
    {
        $plan = $this->packageOnePlan();
        [$tenant, $owner] = $this->makeTenant($plan, 'owner', ['slug' => 'catalogo']);

        $now = now();
        $rows = [];
        $barcodes = [];

        for ($i = 1; $i <= 2000; $i++) {
            $barcode = '7500000'.str_pad((string) $i, 6, '0', STR_PAD_LEFT);
            $barcodes[] = $barcode;
            $rows[] = [
                'barcode' => $barcode,
                'name' => 'Producto semilla '.$i,
                'brand' => 'Marca',
                'presentation' => '1 pieza',
                'category' => 'Despensa',
                'unit' => 'pieza',
                'image_status' => SeedCatalogItem::IMAGE_PENDING,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('seed_catalog_items')->insert($chunk);
        }

        $this->assertSame(2000, SeedCatalogItem::query()->count());

        $result = app(InitialCatalogService::class)->import($tenant->fresh(), $owner, $barcodes, null);

        $this->assertSame(2000, $result['created']);
        $this->assertSame(0, $result['duplicates']);
        $this->assertSame(2000, $tenant->products()->count());
        $this->assertSame(5000, app(PlanAccess::class)->limit($tenant->fresh(), 'max_products'));
    }
}
