<?php

namespace Tests\Feature\Tenancy;

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\StockManager;
use App\Services\Pos\PosDeviceManager;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosSyncPullTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private Branch $branch;

    private Warehouse $warehouse;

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

        $this->branch = $this->tenant->branches()->firstOrFail();
        $this->warehouse = $this->tenant->warehouses()->firstOrFail();

        $this->actingAs($this->owner);
        $this->withHeader('X-Tenant', $this->tenant->slug);
    }

    public function test_full_pull_returns_catalog_and_stock_payloads_with_uuids(): void
    {
        $category = $this->tenant->categories()->create([
            'name' => 'Bebidas',
            'is_active' => true,
        ]);
        $tax = $this->tenant->taxes()->create([
            'name' => 'IVA 16%',
            'rate' => 16,
            'is_included' => false,
            'is_active' => true,
        ]);
        $product = $this->tenant->products()->create([
            'name' => 'Café molido 500g',
            'sku' => 'CAF-001',
            'barcode' => '7501234567890',
            'category_id' => $category->id,
            'tax_id' => $tax->id,
            'unit' => 'unit',
            'price' => 150,
            'cost' => 100,
            'track_stock' => true,
            'is_active' => true,
        ]);

        app(StockManager::class)->recordInitial($product, $this->warehouse, 10, 100, null, 2);

        $token = $this->pairDevice();

        $response = $this->pullJson($token);

        $response->assertOk()
            ->assertJsonPath('api_version', '1')
            ->assertJsonPath('has_more', false)
            ->assertJsonStructure([
                'api_version',
                'cursor',
                'has_more',
                'server_time',
                'changes' => ['products', 'categories', 'taxes', 'branches', 'warehouses', 'stocks', 'cashiers'],
                'deleted',
            ])
            ->assertJsonCount(1, 'changes.products')
            ->assertJsonCount(1, 'changes.categories')
            ->assertJsonCount(1, 'changes.taxes')
            ->assertJsonCount(1, 'changes.branches')
            ->assertJsonCount(1, 'changes.warehouses')
            ->assertJsonCount(1, 'changes.stocks')
            ->assertJsonCount(1, 'changes.cashiers')
            ->assertJsonPath('deleted', []);

        $productPayload = $response->json('changes.products.0');

        $this->assertSame($product->uuid, $productPayload['uuid']);
        $this->assertSame($category->uuid, $productPayload['category_uuid']);
        $this->assertSame($tax->uuid, $productPayload['tax_uuid']);
        $this->assertSame('Café molido 500g', $productPayload['name']);
        $this->assertSame('CAF-001', $productPayload['sku']);
        $this->assertSame('7501234567890', $productPayload['barcode']);
        $this->assertSame('150.00', $productPayload['price']);
        $this->assertSame('100.00', $productPayload['cost']);
        $this->assertTrue($productPayload['track_stock']);
        $this->assertTrue($productPayload['is_active']);
        $this->assertNotNull($productPayload['updated_at']);

        $stockPayload = $response->json('changes.stocks.0');
        $this->assertSame($product->uuid, $stockPayload['product_uuid']);
        $this->assertSame($this->warehouse->uuid, $stockPayload['warehouse_uuid']);
        $this->assertSame('10.000', $stockPayload['quantity']);
        $this->assertSame('2.000', $stockPayload['min_quantity']);

        $this->assertSame($this->branch->uuid, $response->json('changes.branches.0.uuid'));
        $this->assertSame($this->branch->uuid, $response->json('changes.warehouses.0.branch_uuid'));
        $this->assertSame($tax->uuid, $response->json('changes.taxes.0.uuid'));
        $this->assertSame($category->uuid, $response->json('changes.categories.0.uuid'));

        $this->assertIsString($response->json('cursor'));
        $this->assertNotSame('', $response->json('cursor'));
    }

    public function test_incremental_pull_returns_updated_records_and_tombstones_since_cursor(): void
    {
        $tax = $this->tenant->taxes()->create([
            'name' => 'IVA 16%',
            'rate' => 16,
            'is_included' => false,
            'is_active' => true,
        ]);
        $product = $this->tenant->products()->create([
            'name' => 'Producto original',
            'sku' => 'ORI-001',
            'tax_id' => $tax->id,
            'unit' => 'unit',
            'price' => 100,
            'cost' => 50,
            'track_stock' => true,
            'is_active' => true,
        ]);
        $temporaryProduct = $this->tenant->products()->create([
            'name' => 'Producto temporal',
            'sku' => 'TMP-001',
            'unit' => 'unit',
            'price' => 10,
            'cost' => 5,
            'track_stock' => false,
            'is_active' => true,
        ]);

        app(StockManager::class)->recordInitial($product, $this->warehouse, 3, 50);

        $token = $this->pairDevice();
        $initial = $this->pullJson($token)->assertOk();
        $initialCursor = $initial->json('cursor');

        $this->assertCount(2, $initial->json('changes.products'));
        $this->assertSame([], $initial->json('deleted'));

        $this->travel(2)->seconds();

        $product->update([
            'name' => 'Producto actualizado',
            'price' => 125,
        ]);
        app(StockManager::class)->adjust($product, $this->warehouse, 7);
        $deletedUuid = $temporaryProduct->uuid;
        $temporaryProduct->delete();

        $second = $this->pullJson($token, ['cursor' => $initialCursor])->assertOk();

        $this->assertFalse($second->json('has_more'));
        $this->assertCount(1, $second->json('changes.products'));
        $this->assertSame($product->uuid, $second->json('changes.products.0.uuid'));
        $this->assertSame('Producto actualizado', $second->json('changes.products.0.name'));
        $this->assertSame('125.00', $second->json('changes.products.0.price'));
        $this->assertSame([], $second->json('changes.categories'));
        $this->assertSame([], $second->json('changes.taxes'));
        $this->assertSame([], $second->json('changes.branches'));
        $this->assertSame([], $second->json('changes.warehouses'));

        $this->assertCount(1, $second->json('changes.stocks'));
        $this->assertSame('7.000', $second->json('changes.stocks.0.quantity'));

        $this->assertCount(1, $second->json('deleted'));
        $this->assertSame('products', $second->json('deleted.0.resource'));
        $this->assertSame($deletedUuid, $second->json('deleted.0.uuid'));
        $this->assertNotNull($second->json('deleted.0.deleted_at'));

        $third = $this->pullJson($token, ['cursor' => $second->json('cursor')])->assertOk();
        $this->assertFalse($third->json('has_more'));
        $this->assertSame([], $third->json('changes.products'));
        $this->assertSame([], $third->json('changes.stocks'));
        $this->assertSame([], $third->json('deleted'));
    }

    public function test_pull_can_filter_resources_and_validates_cursor_and_resources(): void
    {
        $this->tenant->categories()->create(['name' => 'Categoría', 'is_active' => true]);
        $this->tenant->products()->create([
            'name' => 'Producto',
            'sku' => 'PRO-001',
            'unit' => 'unit',
            'price' => 10,
            'cost' => 5,
            'track_stock' => true,
            'is_active' => true,
        ]);

        $token = $this->pairDevice();
        $response = $this->pullJson($token, ['resources' => 'products,taxes'])->assertOk();

        $this->assertSame(['products', 'taxes'], array_keys($response->json('changes')));
        $this->assertCount(1, $response->json('changes.products'));
        $this->assertCount(0, $response->json('changes.taxes'));

        $this->pullJson($token, ['resources' => 'products,unknown'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('resources');

        $this->pullJson($token, ['cursor' => 'not-a-valid-cursor'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('cursor');

        $this->withHeader('Authorization', '')
            ->getJson(route('api.pos.sync.pull'))
            ->assertUnauthorized();
    }

    public function test_pull_paginates_with_has_more_and_cursor(): void
    {
        config(['pos.sync_page_size' => 1]);

        $first = $this->tenant->products()->create([
            'name' => 'Primero',
            'sku' => 'PAG-001',
            'unit' => 'unit',
            'price' => 10,
            'cost' => 5,
            'track_stock' => true,
            'is_active' => true,
        ]);
        $second = $this->tenant->products()->create([
            'name' => 'Segundo',
            'sku' => 'PAG-002',
            'unit' => 'unit',
            'price' => 20,
            'cost' => 10,
            'track_stock' => true,
            'is_active' => true,
        ]);

        $token = $this->pairDevice();

        $firstPage = $this->pullJson($token)->assertOk();
        $this->assertTrue($firstPage->json('has_more'));
        $this->assertCount(1, $firstPage->json('changes.products'));

        $secondPage = $this->pullJson($token, ['cursor' => $firstPage->json('cursor')])->assertOk();
        $this->assertFalse($secondPage->json('has_more'));
        $this->assertCount(1, $secondPage->json('changes.products'));

        $uuids = [
            $firstPage->json('changes.products.0.uuid'),
            $secondPage->json('changes.products.0.uuid'),
        ];

        sort($uuids);
        $expected = [$first->uuid, $second->uuid];
        sort($expected);
        $this->assertSame($expected, $uuids);

        $thirdPage = $this->pullJson($token, ['cursor' => $secondPage->json('cursor')])->assertOk();
        $this->assertFalse($thirdPage->json('has_more'));
        $this->assertCount(0, $thirdPage->json('changes.products'));
    }

    public function test_tombstones_are_paginated_with_cursor(): void
    {
        $first = $this->tenant->products()->create([
            'name' => 'Temporal 1',
            'sku' => 'TMP-A',
            'unit' => 'unit',
            'price' => 10,
            'cost' => 5,
            'track_stock' => false,
            'is_active' => true,
        ]);
        $second = $this->tenant->products()->create([
            'name' => 'Temporal 2',
            'sku' => 'TMP-B',
            'unit' => 'unit',
            'price' => 10,
            'cost' => 5,
            'track_stock' => false,
            'is_active' => true,
        ]);

        $token = $this->pairDevice();
        $initialCursor = $this->pullJson($token)->assertOk()->json('cursor');

        $this->travel(2)->seconds();
        $first->delete();
        $second->delete();

        config(['pos.sync_page_size' => 1]);

        $firstPage = $this->pullJson($token, ['cursor' => $initialCursor])->assertOk();
        $this->assertTrue($firstPage->json('has_more'));
        $this->assertCount(1, $firstPage->json('deleted'));

        $secondPage = $this->pullJson($token, ['cursor' => $firstPage->json('cursor')])->assertOk();
        $this->assertFalse($secondPage->json('has_more'));
        $this->assertCount(1, $secondPage->json('deleted'));

        $deletedUuids = [
            $firstPage->json('deleted.0.uuid'),
            $secondPage->json('deleted.0.uuid'),
        ];

        sort($deletedUuids);
        $expected = [$first->uuid, $second->uuid];
        sort($expected);
        $this->assertSame($expected, $deletedUuids);
    }

    public function test_pull_is_isolated_between_tenants(): void
    {
        $this->tenant->products()->create([
            'name' => 'Propio',
            'sku' => 'OWN-001',
            'unit' => 'unit',
            'price' => 10,
            'cost' => 5,
            'track_stock' => true,
            'is_active' => true,
        ]);

        $other = Tenant::factory()->create();
        app(TenantProvisioner::class)->provision($other);
        $otherProduct = $other->products()->create([
            'name' => 'Ajeno',
            'sku' => 'OTHER-001',
            'unit' => 'unit',
            'price' => 20,
            'cost' => 10,
            'track_stock' => true,
            'is_active' => true,
        ]);
        $otherTemporary = $other->products()->create([
            'name' => 'Ajeno temporal',
            'sku' => 'OTHER-002',
            'unit' => 'unit',
            'price' => 20,
            'cost' => 10,
            'track_stock' => false,
            'is_active' => true,
        ]);
        $otherTemporary->delete();

        $otherManager = app(PosDeviceManager::class);
        $otherResult = $otherManager->create(
            $other,
            $other->branches()->firstOrFail(),
            $other->warehouses()->firstOrFail(),
            'Caja ajena',
        );
        $otherToken = $otherManager->pair($other, $otherResult['code'])['token'];

        $token = $this->pairDevice();
        $response = $this->pullJson($token)->assertOk();

        $uuids = array_column($response->json('changes.products'), 'uuid');
        $this->assertNotContains($otherProduct->uuid, $uuids);
        $this->assertContains(
            $this->tenant->products()->where('sku', 'OWN-001')->firstOrFail()->uuid,
            $uuids,
        );
        $this->assertSame([], $response->json('deleted'));

        $this->withHeader('Authorization', 'Bearer '.$otherToken)
            ->getJson(route('api.pos.sync.pull'))
            ->assertUnauthorized();
    }

    private function pairDevice(): string
    {
        $manager = app(PosDeviceManager::class);
        $result = $manager->create($this->tenant, $this->branch, $this->warehouse, 'Caja 1');

        return $manager->pair($this->tenant, $result['code'])['token'];
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function pullJson(string $token, array $query = [])
    {
        return $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson(route('api.pos.sync.pull', $query));
    }
}
