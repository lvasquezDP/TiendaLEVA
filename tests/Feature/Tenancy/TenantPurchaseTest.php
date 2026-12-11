<?php

namespace Tests\Feature\Tenancy;

use App\Enums\PurchaseStatus;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TenantPurchaseTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private Warehouse $warehouse;

    private Supplier $supplier;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->owner = User::factory()->create();

        $this->tenant->memberships()->create([
            'user_id' => $this->owner->id,
            'role' => 'owner',
        ]);

        app(TenantProvisioner::class)->provision($this->tenant);
        $this->warehouse = $this->tenant->warehouses()->firstOrFail();

        $tax = $this->tenant->taxes()->create([
            'name' => 'IVA 19%',
            'rate' => 19,
            'is_included' => false,
            'is_active' => true,
        ]);

        $this->supplier = $this->tenant->suppliers()->create([
            'name' => 'Proveedor de prueba',
            'is_active' => true,
        ]);

        $this->product = $this->tenant->products()->create([
            'name' => 'Producto de compra',
            'sku' => 'PUR-1',
            'unit' => 'unit',
            'price' => 150,
            'cost' => 100,
            'tax_id' => $tax->id,
            'track_stock' => true,
            'is_active' => true,
        ]);

        $this->actingAs($this->owner);
        $this->withHeader('X-Tenant', $this->tenant->slug);
    }

    public function test_suppliers_page_renders_and_crud_works(): void
    {
        $this->get(route('tenant.suppliers.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('tenant/suppliers/index'));

        $this->post(route('tenant.suppliers.store'), [
            'name' => 'Proveedor Nuevo',
            'document' => 'NIT-123',
            'contact_name' => 'Ana',
            'email' => 'ana@proveedor.test',
            'phone' => '3001234567',
            'address' => 'Calle 1',
            'notes' => 'Notas',
            'is_active' => true,
        ])->assertRedirect(route('tenant.suppliers.index'));

        $supplier = Supplier::query()->where('name', 'Proveedor Nuevo')->firstOrFail();

        $this->put(route('tenant.suppliers.update', $supplier), [
            'name' => 'Proveedor Nuevo 2',
            'document' => 'NIT-123',
            'contact_name' => 'Ana',
            'email' => 'ana@proveedor.test',
            'phone' => '3001234567',
            'address' => 'Calle 1',
            'notes' => 'Notas',
            'is_active' => false,
        ])->assertRedirect(route('tenant.suppliers.index'));

        $this->assertSame('Proveedor Nuevo 2', $supplier->fresh()->name);
        $this->assertFalse($supplier->fresh()->is_active);

        $this->delete(route('tenant.suppliers.destroy', $supplier))
            ->assertRedirect(route('tenant.suppliers.index'));

        $this->assertDatabaseMissing('suppliers', ['id' => $supplier->id]);
    }

    public function test_purchase_pages_render(): void
    {
        $this->get(route('tenant.purchases.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('tenant/purchases/index'));

        $this->get(route('tenant.purchases.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('tenant/purchases/create'));

        $purchase = $this->createPurchase();

        $this->get(route('tenant.purchases.show', $purchase))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('tenant/purchases/show'));
    }

    public function test_it_creates_a_draft_purchase_with_totals(): void
    {
        $purchase = $this->createPurchase();

        $this->assertSame(PurchaseStatus::Draft, $purchase->status);
        $this->assertEquals(200, (float) $purchase->subtotal);
        $this->assertEquals(38, (float) $purchase->tax_total);
        $this->assertEquals(238, (float) $purchase->total);
        $this->assertSame(1, $purchase->items()->count());

        $this->assertDatabaseMissing('stock_movements', [
            'tenant_id' => $this->tenant->id,
            'reference_type' => Purchase::class,
            'reference_id' => $purchase->id,
        ]);
    }

    public function test_receiving_a_purchase_adds_stock_and_movement(): void
    {
        $purchase = $this->createPurchase();

        $this->post(route('tenant.purchases.receive', $purchase))
            ->assertSessionHas('success');

        $purchase->refresh();

        $this->assertSame(PurchaseStatus::Received, $purchase->status);
        $this->assertNotNull($purchase->received_at);

        $stock = Stock::query()
            ->where('product_id', $this->product->id)
            ->where('warehouse_id', $this->warehouse->id)
            ->firstOrFail();

        $this->assertEquals(2, (float) $stock->quantity);

        $movement = StockMovement::query()
            ->where('reference_type', Purchase::class)
            ->where('reference_id', $purchase->id)
            ->firstOrFail();

        $this->assertSame(StockMovement::TYPE_PURCHASE, $movement->type);
        $this->assertEquals(2, (float) $movement->quantity);
        $this->assertSame($this->warehouse->id, $movement->warehouse_id);
    }

    public function test_receiving_twice_is_rejected(): void
    {
        $purchase = $this->createPurchase();

        $this->post(route('tenant.purchases.receive', $purchase))->assertSessionHas('success');
        $this->post(route('tenant.purchases.receive', $purchase))->assertSessionHas('error');

        $this->assertSame(PurchaseStatus::Received, $purchase->fresh()->status);
        $this->assertSame(1, StockMovement::query()->where('reference_id', $purchase->id)->count());

        $stock = Stock::query()->where('product_id', $this->product->id)->firstOrFail();
        $this->assertEquals(2, (float) $stock->quantity);
    }

    public function test_it_cancels_a_draft_purchase_without_stock(): void
    {
        $purchase = $this->createPurchase();

        $this->post(route('tenant.purchases.cancel', $purchase))
            ->assertSessionHas('success');

        $this->assertSame(PurchaseStatus::Canceled, $purchase->fresh()->status);
        $this->assertDatabaseMissing('stocks', [
            'product_id' => $this->product->id,
            'warehouse_id' => $this->warehouse->id,
        ]);
    }

    public function test_it_rejects_cross_tenant_purchase_references(): void
    {
        $other = Tenant::factory()->create();
        app(TenantProvisioner::class)->provision($other);

        $otherSupplier = $other->suppliers()->create(['name' => 'Proveedor ajeno', 'is_active' => true]);
        $otherWarehouse = $other->warehouses()->firstOrFail();
        $otherProduct = $other->products()->create([
            'name' => 'Producto ajeno',
            'sku' => 'AJENO-PUR',
            'unit' => 'unit',
            'price' => 10,
            'cost' => 5,
            'track_stock' => true,
            'is_active' => true,
        ]);

        $this->post(route('tenant.purchases.store'), [
            'supplier_id' => $otherSupplier->id,
            'warehouse_id' => $otherWarehouse->id,
            'purchased_at' => now()->toDateString(),
            'items' => [
                [
                    'product_id' => $otherProduct->id,
                    'quantity' => '1',
                    'unit_cost' => '5',
                ],
            ],
        ])->assertSessionHasErrors(['supplier_id', 'warehouse_id', 'items.0.product_id']);

        $this->assertDatabaseCount('purchases', 0);
    }

    public function test_supplier_with_purchases_cannot_be_deleted(): void
    {
        $this->createPurchase();

        $this->delete(route('tenant.suppliers.destroy', $this->supplier))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('suppliers', ['id' => $this->supplier->id]);
    }

    private function createPurchase(array $overrides = []): Purchase
    {
        $response = $this->post(route('tenant.purchases.store'), array_merge([
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'document_number' => 'FAC-001',
            'purchased_at' => now()->toDateString(),
            'notes' => '',
            'items' => [
                [
                    'product_id' => $this->product->id,
                    'quantity' => '2',
                    'unit_cost' => '100',
                ],
            ],
        ], $overrides));

        $response->assertSessionHasNoErrors();

        return Purchase::query()->latest('id')->firstOrFail();
    }
}
