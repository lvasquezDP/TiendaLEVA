<?php

namespace Tests\Feature\Tenancy;

use App\Enums\SaleStatus;
use App\Models\PosDevice;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\Tax;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\StockManager;
use App\Services\Pos\PosDeviceManager;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PosSaleSyncTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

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
        $this->warehouse = $this->tenant->warehouses()->firstOrFail();

        $this->actingAs($this->owner);
        $this->withHeader('X-Tenant', $this->tenant->slug);
    }

    public function test_numbering_ranges_are_allocated_disjointly_per_device_and_series(): void
    {
        $deviceOne = $this->createDevice('Caja 1');
        $deviceTwo = $this->createDevice('Caja 2');

        $responseOne = $this->claimRange($deviceOne['token'], ['series' => 'POS', 'size' => 3]);
        $responseOne->assertCreated()
            ->assertJsonPath('api_version', '1')
            ->assertJsonPath('device_uuid', $deviceOne['device']->uuid)
            ->assertJsonPath('series', 'POS')
            ->assertJsonPath('start', 1)
            ->assertJsonPath('end', 3)
            ->assertJsonPath('size', 3);

        $responseTwo = $this->claimRange($deviceTwo['token'], ['series' => 'pos', 'size' => 2]);
        $responseTwo->assertCreated()
            ->assertJsonPath('series', 'POS')
            ->assertJsonPath('start', 4)
            ->assertJsonPath('end', 5);

        $responseThree = $this->claimRange($deviceOne['token'], ['size' => 1]);
        $responseThree->assertCreated()
            ->assertJsonPath('start', 6)
            ->assertJsonPath('end', 6);

        $this->getJson(route('api.pos.me'), ['Authorization' => 'Bearer '.$deviceOne['token']])
            ->assertOk()
            ->assertJsonPath('numbering.default_series', 'POS')
            ->assertJsonPath('numbering.claim_endpoint', '/api/pos/sync/numbering/claim')
            ->assertJsonCount(2, 'numbering.ranges')
            ->assertJsonPath('numbering.ranges.0.start', 6)
            ->assertJsonPath('numbering.ranges.0.end', 6)
            ->assertJsonPath('numbering.ranges.1.start', 1)
            ->assertJsonPath('numbering.ranges.1.end', 3);

        $this->claimRange($deviceOne['token'], ['size' => 1001])
            ->assertStatus(422)
            ->assertJsonValidationErrors('size');

        $this->claimRange($deviceOne['token'], ['series' => 'SERIE DEMASIADO LARGA'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('series');

        $this->withHeader('Authorization', '')
            ->postJson(route('api.pos.sync.numbering.claim'))
            ->assertUnauthorized();
    }

    public function test_push_accepts_sale_creates_items_payments_stock_movement_and_is_idempotent(): void
    {
        $tax = $this->createTax();
        $product = $this->createProduct([
            'tax_id' => $tax->id,
            'price' => 150,
            'cost' => 100,
        ]);
        app(StockManager::class)->recordInitial($product, $this->warehouse, 10, 100);

        $device = $this->createDevice('Caja 1');
        $this->claimRange($device['token'], ['size' => 3]);

        $saleUuid = (string) Str::uuid();
        $sale = [
            'uuid' => $saleUuid,
            'series' => 'POS',
            'number' => 1,
            'sold_at' => '2026-12-17T10:30:00-06:00',
            'notes' => 'Venta mostrador',
            'items' => [[
                'product_uuid' => $product->uuid,
                'quantity' => '2',
                'unit_price' => '150.00',
                'tax_rate' => '16.00',
                'tax_included' => false,
            ]],
            'payments' => [[
                'method' => 'cash',
                'amount' => '348.00',
            ]],
            'totals' => [
                'subtotal' => '300.00',
                'tax_total' => '48.00',
                'total' => '348.00',
            ],
        ];

        $response = $this->pushSale($device['token'], $sale);

        $response->assertOk()
            ->assertJsonPath('api_version', '1')
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.uuid', $saleUuid)
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.series', 'POS')
            ->assertJsonPath('results.0.number', 1)
            ->assertJsonPath('results.0.folio', 'POS-1')
            ->assertJsonPath('results.0.sale_status', 'accepted')
            ->assertJsonPath('results.0.totals.subtotal', '300.00')
            ->assertJsonPath('results.0.totals.tax_total', '48.00')
            ->assertJsonPath('results.0.totals.total', '348.00')
            ->assertJsonPath('results.0.review_reasons', [])
            ->assertJsonPath('results.0.errors', []);

        $storedSale = Sale::query()->where('uuid', $saleUuid)->firstOrFail();

        $this->assertSame($this->tenant->id, $storedSale->tenant_id);
        $this->assertSame($device['device']->id, $storedSale->pos_device_id);
        $this->assertSame($this->warehouse->id, $storedSale->warehouse_id);
        $this->assertNotNull($storedSale->pos_number_range_id);
        $this->assertSame(SaleStatus::Accepted, $storedSale->status);
        $this->assertSame('POS', $storedSale->series);
        $this->assertSame(1, $storedSale->number);
        $this->assertEquals(300, (float) $storedSale->subtotal);
        $this->assertEquals(48, (float) $storedSale->tax_total);
        $this->assertEquals(348, (float) $storedSale->total);
        $this->assertNotNull($storedSale->sold_at);
        $this->assertNotNull($storedSale->synced_at);

        $item = $storedSale->items()->firstOrFail();
        $this->assertSame($product->id, $item->product_id);
        $this->assertSame($product->uuid, $item->product_uuid);
        $this->assertSame('Café molido 500g', $item->product_name);
        $this->assertSame('CAF-001', $item->sku);
        $this->assertEquals(2, (float) $item->quantity);
        $this->assertEquals(150, (float) $item->unit_price);
        $this->assertEquals(100, (float) $item->unit_cost);
        $this->assertEquals(16, (float) $item->tax_rate);
        $this->assertFalse($item->tax_included);
        $this->assertEquals(300, (float) $item->line_subtotal);
        $this->assertEquals(48, (float) $item->line_tax);
        $this->assertEquals(348, (float) $item->line_total);

        $payment = $storedSale->payments()->firstOrFail();
        $this->assertSame('cash', $payment->method);
        $this->assertEquals(348, (float) $payment->amount);
        $this->assertNull($payment->reference);

        $stock = Stock::query()->where('product_id', $product->id)->where('warehouse_id', $this->warehouse->id)->firstOrFail();
        $this->assertEquals(8, (float) $stock->quantity);

        $movement = StockMovement::query()
            ->where('reference_type', Sale::class)
            ->where('reference_id', $storedSale->id)
            ->firstOrFail();

        $this->assertSame(StockMovement::TYPE_SALE, $movement->type);
        $this->assertEquals(-2, (float) $movement->quantity);
        $this->assertEquals(100, (float) $movement->unit_cost);
        $this->assertSame($product->id, $movement->product_id);
        $this->assertSame($this->warehouse->id, $movement->warehouse_id);
        $this->assertSame('Venta POS-1', $movement->notes);

        $duplicate = $this->pushSale($device['token'], $sale);

        $duplicate->assertOk()
            ->assertJsonPath('results.0.status', 'duplicate')
            ->assertJsonPath('results.0.folio', 'POS-1')
            ->assertJsonPath('results.0.sale_status', 'accepted')
            ->assertJsonPath('results.0.totals.total', '348.00');

        $this->assertSame(1, Sale::query()->count());
        $this->assertSame(1, $storedSale->items()->count());
        $this->assertSame(1, $storedSale->payments()->count());
        $this->assertEquals(8, (float) $stock->fresh()->quantity);
        $this->assertSame(1, StockMovement::query()->where('reference_type', Sale::class)->count());
    }

    public function test_oversold_sale_is_accepted_as_needs_review_with_negative_stock(): void
    {
        $product = $this->createProduct([
            'tax_id' => null,
            'price' => 10,
            'cost' => 5,
        ]);
        app(StockManager::class)->recordInitial($product, $this->warehouse, 1, 5);

        $device = $this->createDevice('Caja 1');
        $this->claimRange($device['token'], ['size' => 2]);

        $response = $this->pushSale($device['token'], [
            'uuid' => (string) Str::uuid(),
            'series' => 'POS',
            'number' => 1,
            'sold_at' => '2026-12-17T11:00:00-06:00',
            'items' => [[
                'product_uuid' => $product->uuid,
                'quantity' => '3',
                'unit_price' => '10.00',
                'tax_rate' => '0',
                'tax_included' => false,
            ]],
            'payments' => [['method' => 'cash', 'amount' => '30.00']],
            'totals' => ['subtotal' => '30.00', 'tax_total' => '0.00', 'total' => '30.00'],
        ]);

        $response->assertOk()
            ->assertJsonPath('results.0.status', 'needs_review')
            ->assertJsonPath('results.0.sale_status', 'needs_review')
            ->assertJsonPath('results.0.totals.total', '30.00')
            ->assertJsonPath('results.0.review_reasons.0.type', 'insufficient_stock')
            ->assertJsonPath('results.0.review_reasons.0.product_uuid', $product->uuid)
            ->assertJsonPath('results.0.review_reasons.0.requested', '3.000')
            ->assertJsonPath('results.0.review_reasons.0.available', '1.000');

        $sale = Sale::query()->firstOrFail();
        $this->assertSame(SaleStatus::NeedsReview, $sale->status);
        $this->assertCount(1, $sale->review_reasons ?? []);

        $stock = Stock::query()->where('product_id', $product->id)->where('warehouse_id', $this->warehouse->id)->firstOrFail();
        $this->assertEquals(-2, (float) $stock->quantity);

        $movement = StockMovement::query()->where('reference_type', Sale::class)->firstOrFail();
        $this->assertEquals(-3, (float) $movement->quantity);
    }

    public function test_totals_and_payment_mismatch_marks_sale_needs_review_with_server_totals(): void
    {
        $product = $this->createProduct([
            'tax_id' => null,
            'price' => 100,
            'cost' => 50,
            'track_stock' => false,
        ]);

        $device = $this->createDevice('Caja 1');
        $this->claimRange($device['token'], ['size' => 2]);

        $response = $this->pushSale($device['token'], [
            'uuid' => (string) Str::uuid(),
            'series' => 'POS',
            'number' => 1,
            'sold_at' => '2026-12-17T11:30:00-06:00',
            'items' => [[
                'product_uuid' => $product->uuid,
                'quantity' => '1',
                'unit_price' => '100.00',
                'tax_rate' => '16.00',
                'tax_included' => false,
            ]],
            'payments' => [['method' => 'card', 'amount' => '110.00', 'reference' => 'AUTH-1']],
            'totals' => ['subtotal' => '100.00', 'tax_total' => '16.00', 'total' => '120.00'],
        ]);

        $response->assertOk()
            ->assertJsonPath('results.0.status', 'needs_review')
            ->assertJsonPath('results.0.totals.subtotal', '100.00')
            ->assertJsonPath('results.0.totals.tax_total', '16.00')
            ->assertJsonPath('results.0.totals.total', '116.00');

        $reasons = $response->json('results.0.review_reasons');

        $this->assertContains([
            'type' => 'totals_mismatch',
            'field' => 'total',
            'client' => '120.00',
            'server' => '116.00',
        ], $reasons);
        $this->assertContains([
            'type' => 'payments_mismatch',
            'client' => '110.00',
            'server' => '116.00',
        ], $reasons);

        $sale = Sale::query()->firstOrFail();
        $this->assertSame(SaleStatus::NeedsReview, $sale->status);
        $this->assertEquals(116, (float) $sale->total);
        $this->assertEquals(110, (float) $sale->payments()->firstOrFail()->amount);
        $this->assertSame('AUTH-1', $sale->payments()->firstOrFail()->reference);
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_push_rejects_invalid_folios_unknown_products_and_duplicate_series_number(): void
    {
        $product = $this->createProduct([
            'tax_id' => null,
            'price' => 10,
            'cost' => 5,
        ]);
        app(StockManager::class)->recordInitial($product, $this->warehouse, 5, 5);

        $device = $this->createDevice('Caja 1');
        $this->claimRange($device['token'], ['size' => 2]);

        $baseSale = [
            'series' => 'POS',
            'sold_at' => '2026-12-17T12:00:00-06:00',
            'items' => [[
                'product_uuid' => $product->uuid,
                'quantity' => '1',
                'unit_price' => '10.00',
                'tax_rate' => '0',
                'tax_included' => false,
            ]],
            'payments' => [['method' => 'cash', 'amount' => '10.00']],
            'totals' => ['subtotal' => '10.00', 'tax_total' => '0.00', 'total' => '10.00'],
        ];

        $accepted = $this->pushSale($device['token'], [
            ...$baseSale,
            'uuid' => (string) Str::uuid(),
            'number' => 1,
        ]);
        $accepted->assertOk()->assertJsonPath('results.0.status', 'accepted');

        $outsideRange = $this->pushSale($device['token'], [
            ...$baseSale,
            'uuid' => (string) Str::uuid(),
            'number' => 99,
        ]);
        $outsideRange->assertOk()
            ->assertJsonPath('results.0.status', 'rejected')
            ->assertJsonPath('results.0.sale_status', null)
            ->assertJsonPath('results.0.totals', null);
        $this->assertStringContainsString('no pertenece a un rango', $outsideRange->json('results.0.errors.0'));

        $duplicateNumber = $this->pushSale($device['token'], [
            ...$baseSale,
            'uuid' => (string) Str::uuid(),
            'number' => 1,
        ]);
        $duplicateNumber->assertOk()->assertJsonPath('results.0.status', 'rejected');
        $this->assertStringContainsString('ya fue utilizado', $duplicateNumber->json('results.0.errors.0'));

        $unknownProduct = $this->pushSale($device['token'], [
            ...$baseSale,
            'uuid' => (string) Str::uuid(),
            'number' => 2,
            'items' => [[
                ...$baseSale['items'][0],
                'product_uuid' => (string) Str::uuid(),
            ]],
        ]);
        $unknownProduct->assertOk()->assertJsonPath('results.0.status', 'rejected');
        $this->assertStringContainsString('no existe en esta tienda', $unknownProduct->json('results.0.errors.0'));

        $this->assertSame(1, Sale::query()->count());
        $stock = Stock::query()->where('product_id', $product->id)->firstOrFail();
        $this->assertEquals(4, (float) $stock->quantity);
        $this->assertSame(1, StockMovement::query()->where('reference_type', Sale::class)->count());

        $this->postJson(route('api.pos.sync.push'), ['sales' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors('sales');
    }

    public function test_sales_and_ranges_are_isolated_between_tenants(): void
    {
        $other = Tenant::factory()->create();
        app(TenantProvisioner::class)->provision($other);
        $otherProduct = $other->products()->create([
            'name' => 'Producto ajeno',
            'sku' => 'OTHER-001',
            'unit' => 'unit',
            'price' => 20,
            'cost' => 10,
            'track_stock' => true,
            'is_active' => true,
        ]);
        $otherManager = app(PosDeviceManager::class);
        $otherDevice = $otherManager->create(
            $other,
            $other->branches()->firstOrFail(),
            $other->warehouses()->firstOrFail(),
            'Caja ajena',
        );
        $otherToken = $otherManager->pair($other, $otherDevice['code'])['token'];

        $product = $this->createProduct([
            'tax_id' => null,
            'price' => 10,
            'cost' => 5,
            'track_stock' => false,
        ]);
        $device = $this->createDevice('Caja 1');

        $this->withHeader('X-Tenant', $other->slug)
            ->withHeader('Authorization', 'Bearer '.$otherToken)
            ->postJson(route('api.pos.sync.numbering.claim'), ['series' => 'POS', 'size' => 1])
            ->assertCreated()
            ->assertJsonPath('start', 1);

        $this->withHeader('X-Tenant', $this->tenant->slug)->withHeader('Authorization', '');

        $this->claimRange($device['token'], ['series' => 'POS', 'size' => 1])
            ->assertCreated()
            ->assertJsonPath('start', 1);

        $otherSale = $this->pushSale($device['token'], [
            'uuid' => (string) Str::uuid(),
            'series' => 'POS',
            'number' => 1,
            'sold_at' => '2026-12-17T12:30:00-06:00',
            'items' => [[
                'product_uuid' => $otherProduct->uuid,
                'quantity' => '1',
                'unit_price' => '20.00',
                'tax_rate' => '0',
                'tax_included' => false,
            ]],
            'payments' => [['method' => 'cash', 'amount' => '20.00']],
            'totals' => ['subtotal' => '20.00', 'tax_total' => '0.00', 'total' => '20.00'],
        ]);
        $otherSale->assertOk()->assertJsonPath('results.0.status', 'rejected');
        $this->assertStringContainsString('no existe en esta tienda', $otherSale->json('results.0.errors.0'));

        $this->pushSale($device['token'], [
            'uuid' => (string) Str::uuid(),
            'series' => 'POS',
            'number' => 1,
            'sold_at' => '2026-12-17T12:31:00-06:00',
            'items' => [[
                'product_uuid' => $product->uuid,
                'quantity' => '1',
                'unit_price' => '10.00',
                'tax_rate' => '0',
                'tax_included' => false,
            ]],
            'payments' => [['method' => 'cash', 'amount' => '10.00']],
            'totals' => ['subtotal' => '10.00', 'tax_total' => '0.00', 'total' => '10.00'],
        ])->assertOk()->assertJsonPath('results.0.status', 'accepted');

        $this->assertSame(1, Sale::query()->count());
        $this->assertSame(0, Sale::query()->where('tenant_id', $other->id)->withoutGlobalScope('tenant')->count());

        $this->withHeader('X-Tenant', $this->tenant->slug)
            ->withHeader('Authorization', 'Bearer '.$otherToken)
            ->postJson(route('api.pos.sync.push'), ['sales' => []])
            ->assertUnauthorized();
    }

    /**
     * @return array{token: string, device: PosDevice}
     */
    private function createDevice(string $name): array
    {
        $manager = app(PosDeviceManager::class);
        $result = $manager->create(
            $this->tenant,
            $this->tenant->branches()->firstOrFail(),
            $this->warehouse,
            $name,
        );
        $pair = $manager->pair($this->tenant, $result['code']);

        return [
            'token' => $pair['token'],
            'device' => $result['device'],
        ];
    }

    private function createTax(): Tax
    {
        return $this->tenant->taxes()->create([
            'name' => 'IVA 16%',
            'rate' => 16,
            'is_included' => false,
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createProduct(array $overrides = []): Product
    {
        return $this->tenant->products()->create(array_merge([
            'name' => 'Café molido 500g',
            'sku' => 'CAF-001',
            'unit' => 'unit',
            'price' => 150,
            'cost' => 100,
            'track_stock' => true,
            'is_active' => true,
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function claimRange(string $token, array $payload = [])
    {
        return $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('api.pos.sync.numbering.claim'), $payload);
    }

    /**
     * @param  array<string, mixed>  $sale
     */
    private function pushSale(string $token, array $sale)
    {
        return $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('api.pos.sync.push'), ['sales' => [$sale]]);
    }
}
