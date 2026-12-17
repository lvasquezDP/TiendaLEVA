<?php

namespace Tests\Feature\Tenancy;

use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\SyncTombstone;
use App\Models\Tenant;
use App\Services\Inventory\StockManager;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyncMetadataTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        app(TenantProvisioner::class)->provision($this->tenant);
    }

    public function test_syncable_models_generate_unique_uuids(): void
    {
        $branch = $this->tenant->branches()->firstOrFail();
        $warehouse = $this->tenant->warehouses()->firstOrFail();
        $category = $this->tenant->categories()->create(['name' => 'Bebidas', 'is_active' => true]);
        $tax = $this->tenant->taxes()->create([
            'name' => 'IVA 16%',
            'rate' => 16,
            'is_included' => false,
            'is_active' => true,
        ]);
        $product = $this->tenant->products()->create([
            'name' => 'Café molido 500g',
            'sku' => 'CAF-001',
            'unit' => 'unit',
            'price' => 150,
            'cost' => 100,
            'tax_id' => $tax->id,
            'category_id' => $category->id,
            'track_stock' => true,
            'is_active' => true,
        ]);
        $secondProduct = $this->tenant->products()->create([
            'name' => 'Azúcar 1kg',
            'sku' => 'AZU-001',
            'unit' => 'unit',
            'price' => 40,
            'cost' => 30,
            'track_stock' => true,
            'is_active' => true,
        ]);

        app(StockManager::class)->recordInitial($product, $warehouse, 5, 100, null, 1);

        $stock = Stock::query()->where('product_id', $product->id)->firstOrFail();
        $movement = StockMovement::query()->where('product_id', $product->id)->firstOrFail();

        foreach ([$branch, $warehouse, $category, $tax, $product, $secondProduct, $stock, $movement] as $model) {
            $this->assertTrue(Str::isUuid((string) $model->uuid), get_class($model).' no tiene UUID válido.');
        }

        $this->assertNotSame($product->uuid, $secondProduct->uuid);
        $this->assertSame('products', $product->syncResource());
        $this->assertSame('stock_movements', $movement->syncResource());
    }

    public function test_deleting_a_syncable_model_records_a_tombstone(): void
    {
        $product = $this->tenant->products()->create([
            'name' => 'Producto temporal',
            'sku' => 'TMP-001',
            'unit' => 'unit',
            'price' => 10,
            'cost' => 5,
            'track_stock' => false,
            'is_active' => true,
        ]);
        $uuid = $product->uuid;

        $product->delete();

        $this->assertDatabaseMissing('products', ['id' => $product->id]);

        $tombstone = SyncTombstone::query()
            ->where('resource', 'products')
            ->where('entity_uuid', $uuid)
            ->firstOrFail();

        $this->assertSame($this->tenant->id, $tombstone->tenant_id);
        $this->assertNotNull($tombstone->deleted_at);
    }

    public function test_catalog_and_stock_changes_advance_updated_at_cursor(): void
    {
        $warehouse = $this->tenant->warehouses()->firstOrFail();
        $product = $this->tenant->products()->create([
            'name' => 'Producto cursor',
            'sku' => 'CUR-001',
            'unit' => 'unit',
            'price' => 10,
            'cost' => 5,
            'track_stock' => true,
            'is_active' => true,
        ]);

        $originalUpdatedAt = $product->updated_at;

        $this->travel(2)->seconds();
        $product->update(['name' => 'Producto cursor actualizado']);
        $this->assertTrue($product->fresh()->updated_at->greaterThan($originalUpdatedAt));

        app(StockManager::class)->recordInitial($product, $warehouse, 3, 5);
        $stock = Stock::query()->where('product_id', $product->id)->firstOrFail();
        $stockUpdatedAt = $stock->updated_at;

        $this->travel(2)->seconds();
        app(StockManager::class)->adjust($product, $warehouse, 7);
        $this->assertTrue($stock->fresh()->updated_at->greaterThan($stockUpdatedAt));

        $this->travel(2)->seconds();
        $movement = StockMovement::query()->where('product_id', $product->id)->latest('id')->firstOrFail();
        $movementUpdatedAt = $movement->updated_at;
        $product->update(['description' => 'Cambio de prueba']);
        $this->assertTrue($movement->fresh()->updated_at->equalTo($movementUpdatedAt));
    }
}
