<?php

namespace Tests\Feature\Tenancy;

use App\Models\Category;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\Tax;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TenantCatalogTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private int $warehouseId;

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
        $this->warehouseId = (int) $this->tenant->warehouses()->firstOrFail()->id;

        $this->actingAs($this->owner);
        $this->withHeader('X-Tenant', $this->tenant->slug);
    }

    public function test_catalog_pages_render(): void
    {
        $this->get(route('tenant.products.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('tenant/products/index'));

        $this->get(route('tenant.products.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('tenant/products/create'));

        $this->get(route('tenant.categories.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('tenant/categories/index'));

        $this->get(route('tenant.taxes.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('tenant/taxes/index'));
    }

    public function test_it_creates_a_product_with_initial_stock(): void
    {
        $category = $this->tenant->categories()->create(['name' => 'Bebidas', 'is_active' => true]);
        $tax = $this->tenant->taxes()->create([
            'name' => 'IVA 19%',
            'rate' => 19,
            'is_included' => false,
            'is_active' => true,
        ]);

        $this->post(route('tenant.products.store'), [
            'name' => 'Coca-Cola 600 ml',
            'sku' => 'COCA-600',
            'barcode' => '7701234567890',
            'category_id' => $category->id,
            'tax_id' => $tax->id,
            'description' => 'Botella plástica',
            'unit' => 'unit',
            'price' => '3.50',
            'cost' => '2.00',
            'track_stock' => true,
            'is_active' => true,
            'warehouse_id' => $this->warehouseId,
            'initial_stock' => '10',
            'min_stock' => '3',
        ])->assertRedirect(route('tenant.products.index'));

        $product = Product::query()->where('sku', 'COCA-600')->firstOrFail();

        $this->assertSame($this->tenant->id, $product->tenant_id);
        $this->assertSame($category->id, $product->category_id);
        $this->assertSame($tax->id, $product->tax_id);

        $this->assertDatabaseHas('stocks', [
            'tenant_id' => $this->tenant->id,
            'warehouse_id' => $this->warehouseId,
            'product_id' => $product->id,
            'quantity' => 10,
            'min_quantity' => 3,
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'tenant_id' => $this->tenant->id,
            'warehouse_id' => $this->warehouseId,
            'product_id' => $product->id,
            'user_id' => $this->owner->id,
            'type' => StockMovement::TYPE_INITIAL,
            'quantity' => 10,
        ]);
    }

    public function test_product_index_is_scoped_to_the_current_tenant(): void
    {
        $other = Tenant::factory()->create();
        $other->products()->create([
            'name' => 'Producto ajeno',
            'sku' => 'AJENO-1',
            'unit' => 'unit',
            'price' => 1,
            'cost' => 0,
            'track_stock' => false,
            'is_active' => true,
        ]);

        $this->tenant->products()->create([
            'name' => 'Producto propio',
            'sku' => 'PROPIO-1',
            'unit' => 'unit',
            'price' => 2,
            'cost' => 0,
            'track_stock' => false,
            'is_active' => true,
        ]);

        $this->get(route('tenant.products.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('products.data', 1)
                ->where('products.data.0.sku', 'PROPIO-1'));
    }

    public function test_it_rejects_catalog_references_from_another_tenant(): void
    {
        $other = Tenant::factory()->create();
        $otherCategory = $other->categories()->create(['name' => 'Ajena', 'is_active' => true]);
        $otherTax = $other->taxes()->create([
            'name' => 'Ajeno',
            'rate' => 10,
            'is_included' => false,
            'is_active' => true,
        ]);
        $otherBranch = $other->branches()->create(['name' => 'Sucursal ajena']);
        $otherWarehouse = $other->warehouses()->create([
            'branch_id' => $otherBranch->id,
            'name' => 'Almacén ajeno',
        ]);

        $this->post(route('tenant.products.store'), [
            'name' => 'Producto',
            'sku' => 'CROSS-1',
            'category_id' => $otherCategory->id,
            'tax_id' => $otherTax->id,
            'unit' => 'unit',
            'price' => '1',
            'cost' => '0',
            'track_stock' => true,
            'is_active' => true,
            'warehouse_id' => $otherWarehouse->id,
            'initial_stock' => '1',
        ])->assertSessionHasErrors(['category_id', 'tax_id', 'warehouse_id']);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_it_rejects_duplicate_sku_and_barcode_in_the_same_tenant(): void
    {
        $this->createProductWithStock([
            'sku' => 'DUP-1',
            'barcode' => '7700000000001',
        ]);

        $this->post(route('tenant.products.store'), [
            'name' => 'Duplicado',
            'sku' => 'DUP-1',
            'barcode' => '7700000000001',
            'unit' => 'unit',
            'price' => '1',
            'cost' => '0',
            'track_stock' => false,
            'is_active' => true,
        ])->assertSessionHasErrors(['sku', 'barcode']);

        $this->assertDatabaseCount('products', 1);
    }

    public function test_it_creates_and_updates_categories_and_taxes(): void
    {
        $this->post(route('tenant.categories.store'), [
            'name' => 'Bebidas',
            'description' => 'Líquidos',
            'is_active' => true,
        ])->assertRedirect(route('tenant.categories.index'));

        $category = Category::query()->where('name', 'Bebidas')->firstOrFail();

        $this->put(route('tenant.categories.update', $category), [
            'name' => 'Bebidas frías',
            'description' => 'Líquidos refrigerados',
            'is_active' => false,
        ])->assertRedirect(route('tenant.categories.index'));

        $this->assertSame('Bebidas frías', $category->fresh()->name);
        $this->assertFalse($category->fresh()->is_active);

        $this->post(route('tenant.taxes.store'), [
            'name' => 'IVA 19%',
            'rate' => '19',
            'is_included' => false,
            'is_active' => true,
        ])->assertRedirect(route('tenant.taxes.index'));

        $tax = Tax::query()->where('name', 'IVA 19%')->firstOrFail();

        $this->put(route('tenant.taxes.update', $tax), [
            'name' => 'IVA 19% incluido',
            'rate' => '19.00',
            'is_included' => true,
            'is_active' => true,
        ])->assertRedirect(route('tenant.taxes.index'));

        $this->assertTrue($tax->fresh()->is_included);
    }

    public function test_updating_a_product_does_not_change_stock(): void
    {
        $product = $this->createProductWithStock([
            'sku' => 'UPD-1',
            'initial_stock' => '5',
        ]);

        $this->put(route('tenant.products.update', $product), [
            'name' => 'Producto actualizado',
            'sku' => 'UPD-1',
            'unit' => 'unit',
            'price' => '99',
            'cost' => '10',
            'track_stock' => true,
            'is_active' => true,
            'warehouse_id' => $this->warehouseId,
            'initial_stock' => '999',
            'min_stock' => '1',
        ])->assertRedirect(route('tenant.products.index'));

        $this->assertSame('Producto actualizado', $product->fresh()->name);
        $this->assertSame(1, StockMovement::query()->where('product_id', $product->id)->count());

        $stock = Stock::query()->where('product_id', $product->id)->firstOrFail();
        $this->assertEquals(5, (float) $stock->quantity);
    }

    public function test_product_without_stock_control_does_not_create_stock(): void
    {
        $this->post(route('tenant.products.store'), [
            'name' => 'Servicio',
            'sku' => 'SERV-1',
            'unit' => 'unit',
            'price' => '10',
            'cost' => '0',
            'track_stock' => false,
            'is_active' => true,
            'warehouse_id' => $this->warehouseId,
            'initial_stock' => '5',
            'min_stock' => '1',
        ])->assertRedirect(route('tenant.products.index'));

        $product = Product::query()->where('sku', 'SERV-1')->firstOrFail();

        $this->assertDatabaseMissing('stocks', ['product_id' => $product->id]);
        $this->assertDatabaseMissing('stock_movements', ['product_id' => $product->id]);
    }

    public function test_product_search_filters_the_catalog(): void
    {
        $this->createProductWithStock(['name' => 'Coca-Cola', 'sku' => 'COCA-1']);
        $this->createProductWithStock(['name' => 'Pepsi', 'sku' => 'PEPSI-1']);

        $this->get(route('tenant.products.index', ['search' => 'pepsi']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('products.data', 1)
                ->where('products.data.0.sku', 'PEPSI-1'));
    }

    public function test_product_with_stock_movements_cannot_be_deleted(): void
    {
        $product = $this->createProductWithStock(['sku' => 'DEL-1']);

        $this->delete(route('tenant.products.destroy', $product))
            ->assertRedirect(route('tenant.products.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('products', ['id' => $product->id]);
        $this->assertDatabaseHas('stocks', ['product_id' => $product->id]);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $product->id]);
    }

    public function test_product_without_stock_history_can_be_deleted(): void
    {
        $this->post(route('tenant.products.store'), [
            'name' => 'Servicio desechable',
            'sku' => 'SERV-DEL',
            'unit' => 'unit',
            'price' => '10',
            'cost' => '0',
            'track_stock' => false,
            'is_active' => true,
        ])->assertRedirect(route('tenant.products.index'));

        $product = Product::query()->where('sku', 'SERV-DEL')->firstOrFail();

        $this->delete(route('tenant.products.destroy', $product))
            ->assertRedirect(route('tenant.products.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createProductWithStock(array $overrides = []): Product
    {
        $payload = array_merge([
            'name' => 'Producto de prueba',
            'sku' => 'SKU-'.uniqid(),
            'unit' => 'unit',
            'price' => '10',
            'cost' => '5',
            'track_stock' => true,
            'is_active' => true,
            'warehouse_id' => $this->warehouseId,
            'initial_stock' => '10',
            'min_stock' => '2',
        ], $overrides);

        $this->post(route('tenant.products.store'), $payload)
            ->assertRedirect(route('tenant.products.index'));

        return Product::query()->where('sku', $payload['sku'])->firstOrFail();
    }
}
