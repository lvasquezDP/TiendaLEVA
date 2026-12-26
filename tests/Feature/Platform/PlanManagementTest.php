<?php

namespace Tests\Feature\Platform;

use App\Filament\Resources\Plans\Pages\CreatePlan;
use App\Filament\Resources\Plans\Pages\EditPlan;
use App\Filament\Resources\Plans\Pages\ListPlans;
use App\Filament\Resources\Plans\PlanResource;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PlanManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_platform_admin' => true]);
    }

    public function test_platform_admin_can_create_a_package_with_price_limits_and_features(): void
    {
        Livewire::actingAs($this->admin)
            ->test(CreatePlan::class)
            ->fillForm([
                'name' => 'Paquete Pro',
                'slug' => 'pro',
                'price' => 399,
                'currency' => 'MXN',
                'interval' => 'monthly',
                'stripe_price_id' => 'price_pro',
                'description' => 'Hasta 3 empleados y 2 cajas.',
                'is_active' => true,
                'max_employees' => 3,
                'max_pos_devices' => 2,
                'max_warehouses' => 2,
                'max_branches' => 1,
                'max_products' => 500,
                'max_suppliers' => 20,
                'features' => ['supplier_documents', 'support_chat'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();

        $this->assertSame('Paquete Pro', $plan->name);
        $this->assertSame('399.00', $plan->price);
        $this->assertSame('MXN', $plan->currency);
        $this->assertSame('monthly', $plan->interval);
        $this->assertSame('price_pro', $plan->stripe_price_id);
        $this->assertSame(3, $plan->max_employees);
        $this->assertSame(2, $plan->max_pos_devices);
        $this->assertSame(2, $plan->max_warehouses);
        $this->assertSame(1, $plan->max_branches);
        $this->assertSame(500, $plan->max_products);
        $this->assertSame(20, $plan->max_suppliers);
        $this->assertSame(['supplier_documents', 'support_chat'], $plan->features);
        $this->assertTrue($plan->hasFeature('supplier_documents'));
        $this->assertFalse($plan->hasFeature('scheduled_reports'));

        // An empty limit means unlimited.
        $basic = Livewire::actingAs($this->admin)
            ->test(CreatePlan::class)
            ->fillForm([
                'name' => 'Paquete Libre',
                'slug' => 'libre',
                'price' => 0,
                'currency' => 'MXN',
                'interval' => 'monthly',
                'is_active' => true,
                'max_employees' => null,
                'max_products' => null,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertNotNull($basic);
        $free = Plan::query()->where('slug', 'libre')->firstOrFail();
        $this->assertNull($free->max_employees);
        $this->assertNull($free->max_products);
        $this->assertSame(array_keys(Plan::FEATURES), $free->features);
    }

    public function test_admin_can_edit_limits_and_disable_all_features(): void
    {
        $plan = Plan::factory()->create([
            'name' => 'Paquete Básico',
            'slug' => 'basico',
            'price' => 199,
            'currency' => 'MXN',
            'features' => ['supplier_documents', 'support_chat'],
            'max_products' => 100,
        ]);

        Livewire::actingAs($this->admin)
            ->test(EditPlan::class, ['record' => $plan->getRouteKey()])
            ->fillForm([
                'name' => 'Paquete Básico',
                'slug' => 'basico',
                'price' => 249,
                'currency' => 'MXN',
                'interval' => 'monthly',
                'is_active' => true,
                'max_products' => 50,
                'max_suppliers' => 0,
                'features' => [],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $plan->refresh();

        $this->assertSame('249.00', $plan->price);
        $this->assertSame(50, $plan->max_products);
        $this->assertSame(0, $plan->max_suppliers);
        $this->assertSame([], $plan->features);
        $this->assertSame([], $plan->enabledFeatures());
        $this->assertFalse($plan->hasFeature('supplier_documents'));

        // Legacy plans without explicit features keep only the original functions enabled;
        // multi_store and locations are never inherited implicitly.
        $legacy = Plan::factory()->create(['slug' => 'legacy', 'features' => null]);
        $this->assertSame(Plan::LEGACY_FEATURES, $legacy->enabledFeatures());
        $this->assertTrue($legacy->hasFeature('advanced_reports'));
        $this->assertFalse($legacy->hasFeature('multi_store'));
        $this->assertFalse($legacy->hasFeature('locations'));
    }

    public function test_editing_a_legacy_plan_does_not_accidentally_enable_new_features(): void
    {
        $legacy = Plan::factory()->create([
            'name' => 'Plan legado',
            'slug' => 'legado',
            'features' => null,
        ]);

        Livewire::actingAs($this->admin)
            ->test(EditPlan::class, ['record' => $legacy->getRouteKey()])
            ->fillForm(['name' => 'Plan legado editado'])
            ->call('save')
            ->assertHasNoFormErrors();

        $legacy->refresh();

        $this->assertSame('Plan legado editado', $legacy->name);
        $this->assertSame(Plan::LEGACY_FEATURES, $legacy->enabledFeatures());
        $this->assertFalse($legacy->hasFeature('multi_store'));
        $this->assertFalse($legacy->hasFeature('locations'));
    }

    public function test_paquetes_resource_labels_and_listing(): void
    {
        $plan = Plan::factory()->create([
            'name' => 'Paquete Visible',
            'slug' => 'visible',
            'price' => 99,
            'currency' => 'MXN',
            'max_pos_devices' => 2,
            'features' => ['support_chat'],
        ]);

        $this->assertSame('Paquetes', PlanResource::getNavigationLabel());
        $this->assertSame('paquete', PlanResource::getModelLabel());
        $this->assertSame('paquetes', PlanResource::getPluralModelLabel());

        Livewire::actingAs($this->admin)
            ->test(ListPlans::class)
            ->assertCanSeeTableRecords([$plan])
            ->assertSee('Paquete Visible')
            ->assertSee('99.00 MXN')
            ->assertSee('Cajas: 2');
    }
}
