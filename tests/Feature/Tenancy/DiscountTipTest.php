<?php

namespace Tests\Feature\Tenancy;

use App\Models\CreditNote;
use App\Models\PosDevice;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Inventory\StockManager;
use App\Services\Pos\PosDeviceManager;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DiscountTipTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private int $branchId;

    private int $warehouseId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->owner = User::factory()->create(['name' => 'Dueño Uno']);

        $this->tenant->memberships()->create([
            'user_id' => $this->owner->id,
            'role' => 'owner',
        ]);

        app(TenantProvisioner::class)->provision($this->tenant);
        $this->branchId = $this->tenant->branches()->firstOrFail()->id;
        $this->warehouseId = $this->tenant->warehouses()->firstOrFail()->id;

        $this->actingAs($this->owner);
        $this->withHeader('X-Tenant', $this->tenant->slug);
    }

    public function test_sale_push_applies_line_discounts_and_tip_with_server_calculation(): void
    {
        $product = $this->createProduct(['price' => 100, 'cost' => 60, 'track_stock' => false]);
        $device = $this->createDevice();
        $this->claimRange($device['token'], 3);

        $token = $device['token'];
        $ownerMembership = $this->tenant->memberships()->where('user_id', $this->owner->id)->firstOrFail();

        $this->getJson(route('api.pos.me'), ['Authorization' => 'Bearer '.$token])
            ->assertOk()
            ->assertJsonPath('discounts.cashier_limit_percent', '10.00');

        $saleUuid = (string) Str::uuid();
        $response = $this->pushSale($token, [
            'uuid' => $saleUuid,
            'series' => 'POS',
            'number' => 1,
            'sold_at' => '2026-12-21T10:00:00-06:00',
            'cashier_uuid' => $ownerMembership->uuid,
            'tip_amount' => '20.00',
            'items' => [[
                'product_uuid' => $product->uuid,
                'quantity' => '2',
                'unit_price' => '100.00',
                'discount_type' => 'percent',
                'discount_value' => '10',
                'discount_reason' => 'Promo mostrador',
                'tax_rate' => '16.00',
                'tax_included' => false,
            ]],
            'payments' => [['method' => 'cash', 'amount' => '228.80']],
            'totals' => [
                'subtotal' => '180.00',
                'tax_total' => '28.80',
                'total' => '208.80',
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('results.0.uuid', $saleUuid)
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.discount_total', '20.00')
            ->assertJsonPath('results.0.tip_amount', '20.00')
            ->assertJsonPath('results.0.totals.subtotal', '180.00')
            ->assertJsonPath('results.0.totals.tax_total', '28.80')
            ->assertJsonPath('results.0.totals.total', '208.80')
            ->assertJsonPath('results.0.errors', []);

        $sale = Sale::query()->where('uuid', $saleUuid)->firstOrFail();
        $this->assertSame($ownerMembership->id, $sale->cashier_membership_id);
        $this->assertEquals(180, (float) $sale->subtotal);
        $this->assertEquals(20, (float) $sale->discount_total);
        $this->assertEquals(28.8, (float) $sale->tax_total);
        $this->assertEquals(208.8, (float) $sale->total);
        $this->assertEquals(20, (float) $sale->tip_amount);

        $item = $sale->items()->firstOrFail();
        $this->assertSame('percent', $item->discount_type);
        $this->assertEquals(10, (float) $item->discount_value);
        $this->assertEquals(20, (float) $item->discount_amount);
        $this->assertSame('Promo mostrador', $item->discount_reason);
        $this->assertEquals(180, (float) $item->line_subtotal);
        $this->assertEquals(28.8, (float) $item->line_tax);
        $this->assertEquals(208.8, (float) $item->line_total);

        $mismatchUuid = (string) Str::uuid();
        $mismatch = $this->pushSale($token, [
            'uuid' => $mismatchUuid,
            'series' => 'POS',
            'number' => 2,
            'sold_at' => '2026-12-21T10:05:00-06:00',
            'cashier_uuid' => $ownerMembership->uuid,
            'tip_amount' => '15.00',
            'items' => [[
                'product_uuid' => $product->uuid,
                'quantity' => '1',
                'unit_price' => '100.00',
                'tax_rate' => '0',
                'tax_included' => false,
            ]],
            'payments' => [['method' => 'cash', 'amount' => '100.00']],
            'totals' => ['subtotal' => '100.00', 'tax_total' => '0.00', 'total' => '100.00'],
        ]);

        $mismatch->assertOk()
            ->assertJsonPath('results.0.status', 'needs_review')
            ->assertJsonPath('results.0.review_reasons.0.type', 'payments_mismatch')
            ->assertJsonPath('results.0.review_reasons.0.server', '115.00');

        $this->actingAs($this->owner);
        $this->get(route('tenant.sales.show', $sale))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sale.discount_total', '20.00')
                ->where('sale.tip_amount', '20.00')
                ->where('sale.items.0.discount_amount', '20.00')
                ->where('sale.items.0.discount_reason', 'Promo mostrador'));
    }

    public function test_cashier_discount_limit_and_owner_unlimited_behavior(): void
    {
        config(['pos.cashier_discount_limit_percent' => 10]);

        $cashier = User::factory()->create(['name' => 'Cajera Ana']);
        $cashierMembership = $this->tenant->memberships()->create([
            'user_id' => $cashier->id,
            'role' => 'cashier',
        ]);
        $product = $this->createProduct(['price' => 100, 'cost' => 50, 'track_stock' => false]);
        $device = $this->createDevice();
        $this->claimRange($device['token'], 6);
        $token = $device['token'];

        $withinLimitUuid = (string) Str::uuid();
        $withinLimit = $this->pushSale($token, $this->simpleSalePayload($withinLimitUuid, 1, $product->uuid, $cashierMembership->uuid, [
            'discount_type' => 'percent',
            'discount_value' => '10',
        ], '90.00'));

        $withinLimit->assertOk()->assertJsonPath('results.0.status', 'accepted');

        $overLimitUuid = (string) Str::uuid();
        $overLimit = $this->pushSale($token, $this->simpleSalePayload($overLimitUuid, 2, $product->uuid, $cashierMembership->uuid, [
            'discount_type' => 'percent',
            'discount_value' => '15',
        ], '85.00'));

        $overLimit->assertOk()
            ->assertJsonPath('results.0.status', 'rejected');
        $this->assertStringContainsString('límite permitido', (string) $overLimit->json('results.0.errors.0'));
        $this->assertDatabaseMissing('sales', ['uuid' => $overLimitUuid]);

        $amountOverLimitUuid = (string) Str::uuid();
        $amountOverLimit = $this->pushSale($token, $this->simpleSalePayload($amountOverLimitUuid, 3, $product->uuid, $cashierMembership->uuid, [
            'discount_type' => 'amount',
            'discount_value' => '15',
        ], '85.00'));

        $amountOverLimit->assertOk()->assertJsonPath('results.0.status', 'rejected');
        $this->assertStringContainsString('límite permitido', (string) $amountOverLimit->json('results.0.errors.0'));

        $ownerMembership = $this->tenant->memberships()->where('user_id', $this->owner->id)->firstOrFail();
        $ownerSaleUuid = (string) Str::uuid();
        $ownerSale = $this->pushSale($token, $this->simpleSalePayload($ownerSaleUuid, 4, $product->uuid, $ownerMembership->uuid, [
            'discount_type' => 'percent',
            'discount_value' => '50',
        ], '50.00'));

        $ownerSale->assertOk()
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.discount_total', '50.00');

        $noCashierUuid = (string) Str::uuid();
        $noCashier = $this->pushSale($token, $this->simpleSalePayload($noCashierUuid, 5, $product->uuid, null, [
            'discount_type' => 'percent',
            'discount_value' => '5',
        ], '95.00'));

        $noCashier->assertOk()->assertJsonPath('results.0.status', 'rejected');
        $this->assertStringContainsString('cajero identificado', (string) $noCashier->json('results.0.errors.0'));

        $invalidDiscount = $this->pushSale($token, $this->simpleSalePayload((string) Str::uuid(), 6, $product->uuid, $cashierMembership->uuid, [
            'discount_type' => 'percent',
            'discount_value' => '150',
        ], '0.00'));
        $invalidDiscount->assertOk()->assertJsonPath('results.0.status', 'rejected');
    }

    public function test_credit_note_refund_uses_discounted_line_total_and_excludes_tip(): void
    {
        $product = $this->createProduct(['price' => 100, 'cost' => 40, 'track_stock' => true]);
        app(StockManager::class)->recordInitial($product, $this->tenant->warehouses()->findOrFail($this->warehouseId), 5, 40);

        $ownerMembership = $this->tenant->memberships()->where('user_id', $this->owner->id)->firstOrFail();
        $device = $this->createDevice();
        $this->claimRange($device['token'], 1);

        $saleUuid = (string) Str::uuid();
        $response = $this->pushSale($device['token'], [
            'uuid' => $saleUuid,
            'series' => 'POS',
            'number' => 1,
            'sold_at' => '2026-12-21T10:00:00-06:00',
            'cashier_uuid' => $ownerMembership->uuid,
            'tip_amount' => '20.00',
            'items' => [[
                'product_uuid' => $product->uuid,
                'quantity' => '2',
                'unit_price' => '100.00',
                'discount_type' => 'percent',
                'discount_value' => '10',
                'tax_rate' => '0',
                'tax_included' => false,
            ]],
            'payments' => [['method' => 'cash', 'amount' => '200.00']],
            'totals' => ['subtotal' => '180.00', 'tax_total' => '0.00', 'total' => '180.00'],
        ]);

        $response->assertOk()->assertJsonPath('results.0.status', 'accepted');

        $sale = Sale::query()->where('uuid', $saleUuid)->firstOrFail();

        $this->post(route('tenant.sales.returns.store', $sale), [
            'refund_method' => 'cash',
            'items' => [['sale_item_id' => $sale->items()->firstOrFail()->id, 'quantity' => '1']],
        ])->assertRedirect();

        $firstNote = CreditNote::query()->firstOrFail();
        $this->assertEquals(90, (float) $firstNote->refund_amount);
        $this->assertEquals(10, (float) $firstNote->items()->firstOrFail()->discount_amount);

        $this->post(route('tenant.sales.returns.store', $sale), [
            'refund_method' => 'cash',
            'items' => [['sale_item_id' => $sale->items()->firstOrFail()->id, 'quantity' => '1']],
        ])->assertRedirect();

        $secondNote = CreditNote::query()->orderByDesc('id')->firstOrFail();
        $this->assertEquals(90, (float) $secondNote->refund_amount);
        $this->assertEquals(10, (float) $secondNote->items()->firstOrFail()->discount_amount);

        $this->assertEquals(180, (float) CreditNote::query()->sum('refund_amount'));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createProduct(array $attributes = [])
    {
        return $this->tenant->products()->create(array_merge([
            'name' => 'Producto promoción',
            'sku' => 'PRO-'.Str::upper(Str::random(6)),
            'unit' => 'unit',
            'price' => 100,
            'cost' => 50,
            'track_stock' => true,
            'is_active' => true,
        ], $attributes));
    }

    /**
     * @return array{device: PosDevice, token: string}
     */
    private function createDevice(string $name = 'Caja Descuentos'): array
    {
        $manager = app(PosDeviceManager::class);
        $result = $manager->create(
            $this->tenant,
            $this->tenant->branches()->findOrFail($this->branchId),
            $this->tenant->warehouses()->findOrFail($this->warehouseId),
            $name,
        );

        return [
            'device' => $result['device'],
            'token' => $manager->pair($this->tenant, $result['code'])['token'],
        ];
    }

    private function claimRange(string $token, int $size): void
    {
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('api.pos.sync.numbering.claim'), ['series' => 'POS', 'size' => $size])
            ->assertCreated();
    }

    /**
     * @param  array<string, mixed>  $sale
     */
    private function pushSale(string $token, array $sale)
    {
        return $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('api.pos.sync.push'), ['sales' => [$sale]]);
    }

    /**
     * @param  array<string, mixed>  $discount
     * @return array<string, mixed>
     */
    private function simpleSalePayload(string $uuid, int $number, string $productUuid, ?string $cashierUuid, array $discount, string $paymentAmount): array
    {
        $discountType = $discount['discount_type'] ?? null;
        $discountValue = round((float) ($discount['discount_value'] ?? 0), 2);
        $discountAmount = match ($discountType) {
            'percent' => round(100 * ($discountValue / 100), 2),
            'amount' => min(100.0, $discountValue),
            default => 0.0,
        };
        $netTotal = round(100 - $discountAmount, 2);

        return [
            'uuid' => $uuid,
            'series' => 'POS',
            'number' => $number,
            'sold_at' => '2026-12-21T10:00:00-06:00',
            'cashier_uuid' => $cashierUuid,
            'items' => [[
                'product_uuid' => $productUuid,
                'quantity' => '1',
                'unit_price' => '100.00',
                'discount_type' => $discount['discount_type'] ?? null,
                'discount_value' => $discount['discount_value'] ?? null,
                'tax_rate' => '0',
                'tax_included' => false,
            ]],
            'payments' => [['method' => 'cash', 'amount' => $paymentAmount]],
            'totals' => [
                'subtotal' => number_format($netTotal, 2, '.', ''),
                'tax_total' => '0.00',
                'total' => number_format($netTotal, 2, '.', ''),
            ],
        ];
    }
}
