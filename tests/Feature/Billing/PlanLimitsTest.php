<?php

namespace Tests\Feature\Billing;

use App\Enums\SupplierDocumentSource;
use App\Enums\SupplierDocumentStatus;
use App\Exceptions\PlanLimitException;
use App\Models\Plan;
use App\Models\SupplierDocumentLine;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\PlanAccess;
use App\Services\Billing\SubscriptionManager;
use App\Services\Pos\PosDeviceManager;
use App\Services\Purchasing\SupplierDocumentManager;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PlanLimitsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $planAttributes
     * @return array{0: Tenant, 1: User, 2: Plan}
     */
    private function tenantWithPlan(array $planAttributes = []): array
    {
        $plan = Plan::factory()->create(array_merge([
            'slug' => 'basico',
            'is_active' => true,
        ], $planAttributes));

        $tenant = Tenant::factory()->create();
        $owner = User::factory()->create();

        $tenant->memberships()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
        ]);

        app(TenantProvisioner::class)->provision($tenant);
        app(SubscriptionManager::class)->startTrial($tenant, $plan);

        return [$tenant, $owner, $plan];
    }

    /**
     * @return array<string, mixed>
     */
    private function productPayload(string $sku, string $name = 'Producto'): array
    {
        return [
            'name' => $name,
            'sku' => $sku,
            'unit' => 'unit',
            'price' => '100',
            'cost' => '50',
            'track_stock' => false,
            'is_active' => true,
        ];
    }

    public function test_each_plan_limit_blocks_new_creations_at_the_limit(): void
    {
        [$tenant, $owner] = $this->tenantWithPlan([
            'max_employees' => 1,
            'max_branches' => 1,
            'max_warehouses' => 1,
            'max_products' => 1,
            'max_suppliers' => 1,
            'max_pos_devices' => 1,
            'features' => array_keys(Plan::FEATURES),
        ]);

        $branch = $tenant->branches()->firstOrFail();
        $warehouse = $tenant->warehouses()->firstOrFail();

        $this->actingAs($owner);
        $this->withHeader('X-Tenant', $tenant->slug);

        // Employees (owner does not count): first allowed, second blocked.
        $this->post(route('tenant.team.store'), [
            'name' => 'Cajera Uno',
            'email' => 'cajera1@example.test',
            'password' => 'secret1234',
            'role' => 'cashier',
        ])->assertRedirect(route('tenant.team.index'))->assertSessionHas('success');

        $this->post(route('tenant.team.store'), [
            'name' => 'Cajera Dos',
            'email' => 'cajera2@example.test',
            'password' => 'secret1234',
            'role' => 'cashier',
        ])->assertSessionHas('error');

        $this->assertSame(1, $tenant->memberships()->where('role', '!=', 'owner')->count());
        $this->assertDatabaseMissing('users', ['email' => 'cajera2@example.test']);

        // Branches: provisioning already created the single allowed branch.
        $this->post(route('tenant.branches.store'), [
            'name' => 'Sucursal extra',
            'is_active' => true,
        ])->assertSessionHas('error');
        $this->assertSame(1, $tenant->branches()->count());

        // Warehouses: provisioning already created the single allowed warehouse.
        $this->post(route('tenant.warehouses.store'), [
            'branch_id' => $branch->id,
            'name' => 'Bodega extra',
            'is_default' => false,
        ])->assertSessionHas('error');
        $this->assertSame(1, $tenant->warehouses()->count());

        // Products: first allowed, second blocked.
        $this->post(route('tenant.products.store'), $this->productPayload('SKU-1', 'Producto Uno'))
            ->assertRedirect(route('tenant.products.index'))
            ->assertSessionHas('success');

        $blocked = $this->postJson(route('tenant.products.store'), $this->productPayload('SKU-2', 'Producto Dos'))
            ->assertStatus(422);
        $this->assertStringContainsString('Productos', (string) $blocked->json('message'));

        $this->assertSame(1, $tenant->products()->count());
        $this->assertDatabaseHas('products', ['tenant_id' => $tenant->id, 'sku' => 'SKU-1']);
        $this->assertDatabaseMissing('products', ['tenant_id' => $tenant->id, 'sku' => 'SKU-2']);

        // Suppliers: first allowed, second blocked.
        $this->post(route('tenant.suppliers.store'), [
            'name' => 'Proveedor Uno',
            'is_active' => true,
        ])->assertRedirect(route('tenant.suppliers.index'))->assertSessionHas('success');

        $this->post(route('tenant.suppliers.store'), [
            'name' => 'Proveedor Dos',
            'is_active' => true,
        ])->assertSessionHas('error');
        $this->assertSame(1, $tenant->suppliers()->count());

        // POS devices: first allowed, second blocked.
        $devicePayload = [
            'name' => 'Caja',
            'branch_id' => $branch->id,
            'warehouse_id' => $warehouse->id,
        ];

        $this->post(route('tenant.pos-devices.store'), array_merge($devicePayload, ['name' => 'Caja Uno']))
            ->assertRedirect(route('tenant.pos-devices.index'));
        $this->post(route('tenant.pos-devices.store'), array_merge($devicePayload, ['name' => 'Caja Dos']))
            ->assertSessionHas('error');

        $this->assertSame(1, $tenant->posDevices()->count());
    }

    public function test_downgrading_a_plan_keeps_existing_data_and_only_blocks_new_creations(): void
    {
        [$tenant, $owner, $plan] = $this->tenantWithPlan([
            'max_employees' => null,
            'max_branches' => null,
            'max_warehouses' => null,
            'max_products' => null,
            'max_suppliers' => null,
            'max_pos_devices' => null,
            'features' => array_keys(Plan::FEATURES),
        ]);

        $branch = $tenant->branches()->firstOrFail();
        $warehouse = $tenant->warehouses()->firstOrFail();

        $secondBranch = $tenant->branches()->create(['name' => 'Sucursal Dos']);
        $tenant->warehouses()->create(['branch_id' => $secondBranch->id, 'name' => 'Almacén Dos']);

        $product = $tenant->products()->create([
            'name' => 'Producto Original',
            'sku' => 'SKU-1',
            'unit' => 'unit',
            'price' => 100,
            'cost' => 50,
            'track_stock' => false,
            'is_active' => true,
        ]);

        $secondProduct = $tenant->products()->create([
            'name' => 'Producto Dos',
            'sku' => 'SKU-2',
            'unit' => 'unit',
            'price' => 100,
            'cost' => 50,
            'track_stock' => false,
            'is_active' => true,
        ]);

        $supplier = $tenant->suppliers()->create(['name' => 'Proveedor Uno', 'is_active' => true]);
        $tenant->suppliers()->create(['name' => 'Proveedor Dos', 'is_active' => true]);

        foreach (['a', 'b'] as $suffix) {
            $employee = User::factory()->create();
            $tenant->memberships()->create(['user_id' => $employee->id, 'role' => 'cashier']);
        }

        $deviceManager = app(PosDeviceManager::class);
        $deviceManager->create($tenant, $branch, $warehouse, 'Caja Uno');
        $deviceManager->create($tenant, $branch, $warehouse, 'Caja Dos');

        $plan->update([
            'max_employees' => 1,
            'max_branches' => 1,
            'max_warehouses' => 1,
            'max_products' => 1,
            'max_suppliers' => 1,
            'max_pos_devices' => 0,
        ]);

        $this->assertSame(2, $tenant->products()->count());
        $this->assertSame(2, $tenant->suppliers()->count());
        $this->assertSame(2, $tenant->branches()->count());
        $this->assertSame(2, $tenant->warehouses()->count());
        $this->assertSame(2, $tenant->memberships()->where('role', '!=', 'owner')->count());
        $this->assertSame(2, $tenant->posDevices()->count());

        $this->actingAs($owner);
        $this->withHeader('X-Tenant', $tenant->slug);

        // Existing data can still be edited after the downgrade.
        $this->put(route('tenant.products.update', $product), $this->productPayload('SKU-1', 'Producto Editado'))
            ->assertRedirect(route('tenant.products.index'))
            ->assertSessionHas('success');
        $this->assertSame('Producto Editado', $product->fresh()->name);

        $this->put(route('tenant.suppliers.update', $supplier), [
            'name' => 'Proveedor Editado',
            'is_active' => true,
        ])->assertRedirect(route('tenant.suppliers.index'));
        $this->assertSame('Proveedor Editado', $supplier->fresh()->name);

        // New creations are blocked, including zero-limit features.
        $this->post(route('tenant.products.store'), $this->productPayload('SKU-3', 'Producto Tres'))
            ->assertSessionHas('error');
        $this->post(route('tenant.suppliers.store'), ['name' => 'Proveedor Tres', 'is_active' => true])
            ->assertSessionHas('error');
        $this->post(route('tenant.branches.store'), ['name' => 'Sucursal Tres', 'is_active' => true])
            ->assertSessionHas('error');
        $this->post(route('tenant.warehouses.store'), [
            'branch_id' => $branch->id,
            'name' => 'Almacén Tres',
            'is_default' => false,
        ])->assertSessionHas('error');
        $this->post(route('tenant.team.store'), [
            'name' => 'Empleado Tres',
            'email' => 'empleado3@example.test',
            'password' => 'secret1234',
            'role' => 'cashier',
        ])->assertSessionHas('error');
        $this->post(route('tenant.pos-devices.store'), [
            'name' => 'Caja Tres',
            'branch_id' => $branch->id,
            'warehouse_id' => $warehouse->id,
        ])->assertSessionHas('error');

        $this->assertSame(2, $tenant->products()->count());
        $this->assertSame(2, $tenant->suppliers()->count());
        $this->assertSame(2, $tenant->branches()->count());
        $this->assertSame(2, $tenant->warehouses()->count());
        $this->assertSame(2, $tenant->memberships()->where('role', '!=', 'owner')->count());
        $this->assertSame(2, $tenant->posDevices()->count());
        $this->assertNotNull($secondProduct->fresh());

        $usage = app(PlanAccess::class)->usageSummary($tenant->fresh());
        $this->assertSame(2, $usage['max_products']['used']);
        $this->assertSame(1, $usage['max_products']['limit']);
        $this->assertSame(0, $usage['max_pos_devices']['limit']);
    }

    public function test_tenant_feature_flags_block_modules_and_are_isolated_per_tenant(): void
    {
        $restrictedPlan = Plan::factory()->create([
            'slug' => 'basico',
            'is_active' => true,
            'features' => [],
        ]);
        $fullPlan = Plan::factory()->create([
            'slug' => 'pro',
            'is_active' => true,
            'features' => null,
        ]);

        $restricted = Tenant::factory()->create();
        $restrictedOwner = User::factory()->create();
        $restricted->memberships()->create(['user_id' => $restrictedOwner->id, 'role' => 'owner']);
        app(TenantProvisioner::class)->provision($restricted);
        app(SubscriptionManager::class)->startTrial($restricted, $restrictedPlan);

        $full = Tenant::factory()->create();
        $fullOwner = User::factory()->create();
        $full->memberships()->create(['user_id' => $fullOwner->id, 'role' => 'owner']);
        app(TenantProvisioner::class)->provision($full);
        app(SubscriptionManager::class)->startTrial($full, $fullPlan);

        $this->actingAs($restrictedOwner);
        $this->withHeader('X-Tenant', $restricted->slug);

        $this->get(route('tenant.supplier-documents.index'))->assertForbidden();
        $this->get(route('tenant.support.index'))->assertForbidden();
        $this->get(route('tenant.reports.schedule.index'))->assertForbidden();
        $this->get(route('tenant.reports.export', ['section' => 'summary']))->assertForbidden();

        $this->get(route('tenant.reports.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/reports/index')
                ->where('advancedEnabled', false)
                ->where('report.inventory.rows', [])
                ->where('report.purchases.rows', [])
                ->where('tenantFeatures.supplier_documents', false)
                ->where('tenantFeatures.advanced_reports', false)
                ->where('tenantFeatures.scheduled_reports', false)
                ->where('tenantFeatures.support_chat', false));

        $this->actingAs($fullOwner);
        $this->withHeader('X-Tenant', $full->slug);

        $this->get(route('tenant.supplier-documents.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('tenant/supplier-documents/index'));

        $this->get(route('tenant.support.index'))->assertOk();
        $this->get(route('tenant.reports.schedule.index'))->assertOk();

        $this->get(route('tenant.reports.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('advancedEnabled', true)
                ->where('tenantFeatures.supplier_documents', true));

        $this->get(route('tenant.reports.export', ['section' => 'summary']))->assertOk();

        // Platform admins retain support access even when the tenant plan disables a feature.
        $admin = User::factory()->create(['is_platform_admin' => true]);
        $this->actingAs($admin);
        $this->withHeader('X-Tenant', $restricted->slug);
        $this->get(route('tenant.supplier-documents.index'))->assertOk();
        $this->get(route('tenant.support.index'))->assertOk();
    }

    public function test_csv_import_blocks_new_products_over_limit_but_still_updates_existing_ones(): void
    {
        Storage::fake('local');

        [$tenant, $owner] = $this->tenantWithPlan(['max_products' => 1]);

        $existing = $tenant->products()->create([
            'name' => 'Existente',
            'sku' => 'SKU-EXIST',
            'unit' => 'unit',
            'price' => 100,
            'cost' => 50,
            'track_stock' => false,
            'is_active' => true,
        ]);

        $this->actingAs($owner);
        $this->withHeader('X-Tenant', $tenant->slug);

        $file = $this->uploadCsv(implode("\n", [
            'nombre,sku,precio',
            'Nuevo,SKU-NEW,120',
            'Existente editado,SKU-EXIST,150',
        ]));

        $this->post(route('tenant.products.import.confirm', $file), [
            'warehouse_id' => $tenant->warehouses()->firstOrFail()->id,
        ])->assertSessionHas('error');

        $this->assertSame(1, $tenant->products()->count());
        $this->assertDatabaseMissing('products', ['tenant_id' => $tenant->id, 'sku' => 'SKU-NEW']);
        $this->assertSame(100.0, (float) $existing->fresh()->price);

        $updateOnly = $this->uploadCsv(implode("\n", [
            'nombre,sku,precio',
            'Existente actualizado,SKU-EXIST,175',
        ]));

        $this->post(route('tenant.products.import.confirm', $updateOnly), [
            'warehouse_id' => $tenant->warehouses()->firstOrFail()->id,
        ])->assertRedirect(route('tenant.products.index'))->assertSessionHas('success');

        $this->assertSame(1, $tenant->products()->count());
        $this->assertSame('Existente actualizado', $existing->fresh()->name);
        $this->assertSame(175.0, (float) $existing->fresh()->price);
    }

    public function test_creating_a_product_from_a_supplier_document_respects_the_product_limit(): void
    {
        [$tenant, $owner, $plan] = $this->tenantWithPlan(['max_products' => 0]);

        $document = $tenant->supplierDocuments()->create([
            'status' => SupplierDocumentStatus::Review,
            'source' => SupplierDocumentSource::Xml,
            'original_name' => 'factura.xml',
            'file_path' => 'supplier-documents/test/factura.xml',
        ]);

        $line = SupplierDocumentLine::query()->create([
            'tenant_id' => $tenant->id,
            'supplier_document_id' => $document->id,
            'line_number' => 1,
            'description' => 'Producto de factura',
            'quantity' => 1,
            'unit_cost' => 10,
        ]);

        try {
            app(SupplierDocumentManager::class)->createProductForLine($document, $line, [
                'name' => 'Producto desde factura',
                'sku' => 'FAC-PROD-1',
                'unit' => 'unit',
                'price' => 20,
                'cost' => 10,
            ]);

            $this->fail('Se esperaba PlanLimitException.');
        } catch (PlanLimitException $exception) {
            $this->assertStringContainsString('Productos', $exception->getMessage());
        }

        $this->assertSame(0, $tenant->products()->count());
        $this->assertNull($line->fresh()->product_id);
        $this->assertNull($document->fresh()->purchase_id);
    }

    private function uploadCsv(string $csv): string
    {
        $response = $this->post(route('tenant.products.import.store'), [
            'file' => UploadedFile::fake()->createWithContent('productos.csv', $csv),
        ]);

        $response->assertRedirect();

        $location = (string) $response->headers->get('Location');
        $this->assertStringContainsString('/products/import/', $location);

        return basename((string) parse_url($location, PHP_URL_PATH));
    }
}
