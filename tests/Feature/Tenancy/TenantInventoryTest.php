<?php

namespace Tests\Feature\Tenancy;

use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\StockManager;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TenantInventoryTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private Warehouse $warehouse;

    private Warehouse $secondWarehouse;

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

        $branch = $this->tenant->branches()->create(['name' => 'Sucursal secundaria']);
        $this->secondWarehouse = $this->tenant->warehouses()->create([
            'branch_id' => $branch->id,
            'name' => 'Almacén secundario',
        ]);

        $this->actingAs($this->owner);
        $this->withHeader('X-Tenant', $this->tenant->slug);
    }

    public function test_inventory_index_renders_and_filters_low_stock(): void
    {
        $this->createProduct('INV-OK', 10, 2);
        $lowProduct = $this->createProduct('INV-LOW', 1, 5);

        $this->get(route('tenant.inventory.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/inventory/index')
                ->has('stocks.data', 2)
                ->where('lowStockCount', 1));

        $this->get(route('tenant.inventory.index', ['low_stock' => 1]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('stocks.data', 1)
                ->where('stocks.data.0.product.sku', $lowProduct->sku)
                ->where('stocks.data.0.is_low', true));
    }

    public function test_manual_adjustment_updates_stock_and_records_signed_movements(): void
    {
        $product = $this->createProduct('INV-ADJ', 10, 2);

        $this->post(route('tenant.inventory.adjust'), [
            'product_id' => $product->id,
            'warehouse_id' => $this->warehouse->id,
            'new_quantity' => '7.5',
            'notes' => 'Conteo físico',
        ])->assertSessionHasNoErrors();

        $stock = Stock::query()->where('product_id', $product->id)->firstOrFail();
        $this->assertEquals(7.5, (float) $stock->quantity);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => StockMovement::TYPE_ADJUSTMENT,
            'quantity' => -2.5,
            'user_id' => $this->owner->id,
            'notes' => 'Conteo físico',
        ]);

        $this->post(route('tenant.inventory.adjust'), [
            'product_id' => $product->id,
            'warehouse_id' => $this->warehouse->id,
            'new_quantity' => '12',
        ])->assertSessionHasNoErrors();

        $this->assertEquals(12, (float) $stock->fresh()->quantity);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => StockMovement::TYPE_ADJUSTMENT,
            'quantity' => 4.5,
        ]);

        $movementCount = StockMovement::query()->where('product_id', $product->id)->count();

        $this->post(route('tenant.inventory.adjust'), [
            'product_id' => $product->id,
            'warehouse_id' => $this->warehouse->id,
            'new_quantity' => '12',
        ])->assertSessionHasNoErrors();

        $this->assertSame($movementCount, StockMovement::query()->where('product_id', $product->id)->count());
    }

    public function test_transfer_moves_stock_and_records_two_movements(): void
    {
        $product = $this->createProduct('INV-TRANSFER', 10, 2);

        $this->post(route('tenant.inventory.transfer'), [
            'product_id' => $product->id,
            'from_warehouse_id' => $this->warehouse->id,
            'to_warehouse_id' => $this->secondWarehouse->id,
            'quantity' => '3',
            'notes' => 'Mover a sucursal',
        ])->assertSessionHasNoErrors();

        $sourceStock = Stock::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $this->warehouse->id)
            ->firstOrFail();

        $destinationStock = Stock::query()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $this->secondWarehouse->id)
            ->firstOrFail();

        $this->assertEquals(7, (float) $sourceStock->quantity);
        $this->assertEquals(3, (float) $destinationStock->quantity);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'warehouse_id' => $this->warehouse->id,
            'type' => StockMovement::TYPE_TRANSFER_OUT,
            'quantity' => -3,
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'warehouse_id' => $this->secondWarehouse->id,
            'type' => StockMovement::TYPE_TRANSFER_IN,
            'quantity' => 3,
        ]);
    }

    public function test_transfer_rejects_insufficient_stock(): void
    {
        $product = $this->createProduct('INV-LOW-TRANSFER', 1, 0);

        $this->post(route('tenant.inventory.transfer'), [
            'product_id' => $product->id,
            'from_warehouse_id' => $this->warehouse->id,
            'to_warehouse_id' => $this->secondWarehouse->id,
            'quantity' => '5',
        ])->assertSessionHasErrors('quantity');

        $this->assertEquals(
            1,
            (float) Stock::query()
                ->where('product_id', $product->id)
                ->where('warehouse_id', $this->warehouse->id)
                ->value('quantity'),
        );

        $this->assertDatabaseMissing('stocks', [
            'product_id' => $product->id,
            'warehouse_id' => $this->secondWarehouse->id,
        ]);

        $this->assertSame(1, StockMovement::query()->where('product_id', $product->id)->count());
    }

    public function test_it_rejects_cross_tenant_inventory_references(): void
    {
        $other = Tenant::factory()->create();
        app(TenantProvisioner::class)->provision($other);

        $otherProduct = $other->products()->create([
            'name' => 'Producto ajeno',
            'sku' => 'AJENO-INV',
            'unit' => 'unit',
            'price' => 1,
            'cost' => 0,
            'track_stock' => true,
            'is_active' => true,
        ]);

        $otherWarehouse = $other->warehouses()->firstOrFail();

        $this->post(route('tenant.inventory.adjust'), [
            'product_id' => $otherProduct->id,
            'warehouse_id' => $otherWarehouse->id,
            'new_quantity' => '5',
        ])->assertSessionHasErrors(['product_id', 'warehouse_id']);

        $this->assertDatabaseMissing('stocks', [
            'tenant_id' => $this->tenant->id,
            'product_id' => $otherProduct->id,
        ]);
    }

    public function test_movements_page_lists_and_filters_history(): void
    {
        $product = $this->createProduct('INV-HISTORY', 4, 0);

        $this->post(route('tenant.inventory.adjust'), [
            'product_id' => $product->id,
            'warehouse_id' => $this->warehouse->id,
            'new_quantity' => '6',
            'notes' => 'Reposición',
        ])->assertSessionHasNoErrors();

        $this->get(route('tenant.inventory.movements'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/inventory/movements')
                ->has('movements.data', 2));

        $this->get(route('tenant.inventory.movements', ['type' => StockMovement::TYPE_ADJUSTMENT]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('movements.data', 1)
                ->where('movements.data.0.type', StockMovement::TYPE_ADJUSTMENT)
                ->where('movements.data.0.quantity', 2));
    }

    public function test_inventory_is_scoped_to_the_current_tenant(): void
    {
        $this->createProduct('OWN-INV', 3, 0);

        $other = Tenant::factory()->create();
        app(TenantProvisioner::class)->provision($other);
        $otherWarehouse = $other->warehouses()->firstOrFail();
        $otherProduct = $other->products()->create([
            'name' => 'Stock ajeno',
            'sku' => 'OTHER-INV',
            'unit' => 'unit',
            'price' => 1,
            'cost' => 0,
            'track_stock' => true,
            'is_active' => true,
        ]);
        app(StockManager::class)->recordInitial($otherProduct, $otherWarehouse, 9, 0);

        $this->get(route('tenant.inventory.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('stocks.data', 1)
                ->where('stocks.data.0.product.sku', 'OWN-INV'));
    }

    private function createProduct(string $sku, float $quantity, float $minQuantity): Product
    {
        $product = $this->tenant->products()->create([
            'name' => 'Producto '.$sku,
            'sku' => $sku,
            'unit' => 'unit',
            'price' => 10,
            'cost' => 5,
            'track_stock' => true,
            'is_active' => true,
        ]);

        app(StockManager::class)->recordInitial(
            $product,
            $this->warehouse,
            $quantity,
            5,
            $this->owner,
            $minQuantity,
        );

        return $product;
    }
}
