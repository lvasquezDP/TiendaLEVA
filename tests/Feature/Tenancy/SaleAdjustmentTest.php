<?php

namespace Tests\Feature\Tenancy;

use App\Models\CashSession;
use App\Models\CreditNote;
use App\Models\PosDevice;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Pos\CashSessionManager;
use App\Services\Pos\PosDeviceManager;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SaleAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private int $branchId;

    private int $warehouseId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['timezone' => 'America/Mexico_City']);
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

    public function test_positive_adjustment_is_persisted_idempotent_and_reported(): void
    {
        $product = $this->createProduct(['price' => 100, 'cost' => 0, 'track_stock' => false]);
        $ownerMembership = $this->tenant->memberships()->where('user_id', $this->owner->id)->firstOrFail();
        $device = $this->createDevice();
        $this->claimRange($device['token'], 4);

        $saleUuid = (string) Str::uuid();
        $payload = [
            'uuid' => $saleUuid,
            'series' => 'POS',
            'number' => 1,
            'sold_at' => '2026-12-21T10:00:00-06:00',
            'cashier_uuid' => $ownerMembership->uuid,
            'adjustment_amount' => '15.00',
            'adjustment_reason' => 'Cargo por envío',
            'items' => [[
                'product_uuid' => $product->uuid,
                'quantity' => '1',
                'unit_price' => '100.00',
                'tax_rate' => '0',
                'tax_included' => false,
            ]],
            'payments' => [['method' => 'cash', 'amount' => '115.00']],
            'totals' => ['subtotal' => '100.00', 'tax_total' => '0.00', 'total' => '115.00'],
        ];

        $response = $this->pushSale($device['token'], $payload);

        $response->assertOk()
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.adjustment_amount', '15.00')
            ->assertJsonPath('results.0.adjustment_reason', 'Cargo por envío')
            ->assertJsonPath('results.0.totals.total', '115.00')
            ->assertJsonPath('results.0.errors', []);

        $sale = Sale::query()->where('uuid', $saleUuid)->firstOrFail();
        $this->assertEquals(100, (float) $sale->subtotal);
        $this->assertEquals(15, (float) $sale->adjustment_amount);
        $this->assertSame('Cargo por envío', $sale->adjustment_reason);
        $this->assertEquals(115, (float) $sale->total);

        // Reintento offline/idempotente: no duplica venta ni pierde el ajuste.
        $duplicate = $this->pushSale($device['token'], $payload);

        $duplicate->assertOk()
            ->assertJsonPath('results.0.status', 'duplicate')
            ->assertJsonPath('results.0.adjustment_amount', '15.00')
            ->assertJsonPath('results.0.totals.total', '115.00');
        $this->assertSame(1, Sale::query()->where('uuid', $saleUuid)->count());

        // Venta antigua en cola sin adjustment_amount vale cero.
        $legacyUuid = (string) Str::uuid();
        $legacy = $this->pushSale($device['token'], [
            'uuid' => $legacyUuid,
            'series' => 'POS',
            'number' => 2,
            'sold_at' => '2026-12-21T10:05:00-06:00',
            'cashier_uuid' => $ownerMembership->uuid,
            'items' => [[
                'product_uuid' => $product->uuid,
                'quantity' => '1',
                'unit_price' => '100.00',
                'tax_rate' => '0',
                'tax_included' => false,
            ]],
            'payments' => [['method' => 'card', 'amount' => '100.00']],
            'totals' => ['subtotal' => '100.00', 'tax_total' => '0.00', 'total' => '100.00'],
        ]);

        $legacy->assertOk()->assertJsonPath('results.0.status', 'accepted');
        $legacySale = Sale::query()->where('uuid', $legacyUuid)->firstOrFail();
        $this->assertEquals(0, (float) $legacySale->adjustment_amount);
        $this->assertNull($legacySale->adjustment_reason);

        // Ajuste negativo libre para dueño; el total nunca queda negativo.
        $ownerNegativeUuid = (string) Str::uuid();
        $ownerNegative = $this->pushSale($device['token'], [
            'uuid' => $ownerNegativeUuid,
            'series' => 'POS',
            'number' => 3,
            'sold_at' => '2026-12-21T10:10:00-06:00',
            'cashier_uuid' => $ownerMembership->uuid,
            'adjustment_amount' => '-50.00',
            'items' => [[
                'product_uuid' => $product->uuid,
                'quantity' => '1',
                'unit_price' => '100.00',
                'tax_rate' => '0',
                'tax_included' => false,
            ]],
            'payments' => [['method' => 'cash', 'amount' => '50.00']],
            'totals' => ['subtotal' => '100.00', 'tax_total' => '0.00', 'total' => '50.00'],
        ]);

        $ownerNegative->assertOk()
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.adjustment_amount', '-50.00');

        $negativeTotalUuid = (string) Str::uuid();
        $negativeTotal = $this->pushSale($device['token'], [
            'uuid' => $negativeTotalUuid,
            'series' => 'POS',
            'number' => 4,
            'sold_at' => '2026-12-21T10:15:00-06:00',
            'cashier_uuid' => $ownerMembership->uuid,
            'adjustment_amount' => '-150.00',
            'items' => [[
                'product_uuid' => $product->uuid,
                'quantity' => '1',
                'unit_price' => '100.00',
                'tax_rate' => '0',
                'tax_included' => false,
            ]],
            'payments' => [['method' => 'cash', 'amount' => '0.00']],
            'totals' => ['subtotal' => '100.00', 'tax_total' => '0.00', 'total' => '0.00'],
        ]);

        $negativeTotal->assertOk()->assertJsonPath('results.0.status', 'rejected');
        $this->assertStringContainsString('negativo', (string) $negativeTotal->json('results.0.errors.0'));
        $this->assertDatabaseMissing('sales', ['uuid' => $negativeTotalUuid]);

        $invalidUuid = (string) Str::uuid();
        $invalid = $this->pushSale($device['token'], [
            'uuid' => $invalidUuid,
            'series' => 'POS',
            'number' => 4,
            'sold_at' => '2026-12-21T10:20:00-06:00',
            'cashier_uuid' => $ownerMembership->uuid,
            'adjustment_amount' => 'abc',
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
        $invalid->assertOk()->assertJsonPath('results.0.status', 'rejected');
        $this->assertDatabaseMissing('sales', ['uuid' => $invalidUuid]);

        $this->get(route('tenant.sales.show', $sale))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sale.adjustment_amount', '15.00')
                ->where('sale.adjustment_reason', 'Cargo por envío')
                ->where('sale.total', '115.00'));

        $this->get(route('tenant.reports.index', ['from' => '2026-12-21', 'to' => '2026-12-21']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.summary.sales_count', 3)
                ->where('report.summary.gross_sales', '265.00')
                ->where('report.summary.adjustment_total', '-35.00')
                ->where('report.summary.net_adjustment', '-35.00')
                ->where('report.summary.net_sales', '265.00')
                ->where('report.summary.net_subtotal', '300.00')
                ->where('report.summary.gross_profit', '265.00'));
    }

    public function test_cashier_negative_adjustment_respects_limit_and_requires_cashier(): void
    {
        config(['pos.cashier_discount_limit_percent' => 10]);

        $cashierUser = User::factory()->create(['name' => 'Cajera Ana']);
        $cashierMembership = $this->tenant->memberships()->create([
            'user_id' => $cashierUser->id,
            'role' => 'cashier',
        ]);
        $ownerMembership = $this->tenant->memberships()->where('user_id', $this->owner->id)->firstOrFail();
        $product = $this->createProduct(['price' => 100, 'cost' => 0, 'track_stock' => false]);
        $device = $this->createDevice();
        $this->claimRange($device['token'], 7);

        $withinLimitUuid = (string) Str::uuid();
        $withinLimit = $this->pushSale($device['token'], $this->adjustedSalePayload(
            $withinLimitUuid,
            1,
            $product->uuid,
            $cashierMembership->uuid,
            '-10.00',
            '90.00',
        ));

        $withinLimit->assertOk()
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.adjustment_amount', '-10.00');

        $overLimitUuid = (string) Str::uuid();
        $overLimit = $this->pushSale($device['token'], $this->adjustedSalePayload(
            $overLimitUuid,
            2,
            $product->uuid,
            $cashierMembership->uuid,
            '-15.00',
            '85.00',
        ));

        $overLimit->assertOk()->assertJsonPath('results.0.status', 'rejected');
        $this->assertStringContainsString('límite permitido', (string) $overLimit->json('results.0.errors.0'));
        $this->assertDatabaseMissing('sales', ['uuid' => $overLimitUuid]);

        $noCashierUuid = (string) Str::uuid();
        $noCashier = $this->pushSale($device['token'], $this->adjustedSalePayload(
            $noCashierUuid,
            3,
            $product->uuid,
            null,
            '-5.00',
            '95.00',
        ));

        $noCashier->assertOk()->assertJsonPath('results.0.status', 'rejected');
        $this->assertStringContainsString('cajero identificado', (string) $noCashier->json('results.0.errors.0'));
        $this->assertDatabaseMissing('sales', ['uuid' => $noCashierUuid]);

        // Dueño sin límite: ajuste negativo grande permitido mientras el total no sea negativo.
        $ownerUuid = (string) Str::uuid();
        $ownerSale = $this->pushSale($device['token'], $this->adjustedSalePayload(
            $ownerUuid,
            4,
            $product->uuid,
            $ownerMembership->uuid,
            '-90.00',
            '10.00',
        ));

        $ownerSale->assertOk()
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.adjustment_amount', '-90.00')
            ->assertJsonPath('results.0.totals.total', '10.00');

        // Ajuste positivo permitido aunque el cajero tenga límite.
        $positiveUuid = (string) Str::uuid();
        $positive = $this->pushSale($device['token'], $this->adjustedSalePayload(
            $positiveUuid,
            5,
            $product->uuid,
            $cashierMembership->uuid,
            '25.00',
            '125.00',
        ));

        $positive->assertOk()
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.adjustment_amount', '25.00');
    }

    public function test_returns_prorate_adjustment_and_cash_expected_reconciles(): void
    {
        $product = $this->createProduct(['price' => 100, 'cost' => 0, 'track_stock' => false]);
        $ownerMembership = $this->tenant->memberships()->where('user_id', $this->owner->id)->firstOrFail();
        $device = $this->createDevice();
        $this->claimRange($device['token'], 3);

        $sessionUuid = (string) Str::uuid();
        $this->withHeader('Authorization', 'Bearer '.$device['token'])
            ->postJson(route('api.pos.sync.cash-sessions'), [
                'events' => [[
                    'uuid' => $sessionUuid,
                    'type' => 'opened',
                    'opened_at' => '2026-12-21T09:00:00-06:00',
                    'opening_amount' => '500.00',
                    'cashier_uuid' => $ownerMembership->uuid,
                ]],
            ])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'accepted');

        $saleUuid = (string) Str::uuid();
        $this->pushSale($device['token'], [
            'uuid' => $saleUuid,
            'series' => 'POS',
            'number' => 1,
            'sold_at' => '2026-12-21T10:00:00-06:00',
            'cash_session_uuid' => $sessionUuid,
            'cashier_uuid' => $ownerMembership->uuid,
            'adjustment_amount' => '40.00',
            'adjustment_reason' => 'Servicio extra',
            'items' => [[
                'product_uuid' => $product->uuid,
                'quantity' => '2',
                'unit_price' => '100.00',
                'tax_rate' => '0',
                'tax_included' => false,
            ]],
            'payments' => [['method' => 'cash', 'amount' => '240.00']],
            'totals' => ['subtotal' => '200.00', 'tax_total' => '0.00', 'total' => '240.00'],
        ])->assertOk()->assertJsonPath('results.0.status', 'accepted');

        $session = CashSession::query()->where('uuid', $sessionUuid)->firstOrFail();
        $this->assertEquals(740, (float) app(CashSessionManager::class)->expectedAmount($session));

        $returnOneUuid = (string) Str::uuid();
        $returnOnePayload = [
            'uuid' => $returnOneUuid,
            'sale_uuid' => $saleUuid,
            'cash_session_uuid' => $sessionUuid,
            'cashier_uuid' => $ownerMembership->uuid,
            'refund_method' => 'cash',
            'returned_at' => '2026-12-21T11:00:00-06:00',
            'items' => [['product_uuid' => $product->uuid, 'quantity' => '1']],
        ];

        $this->pushReturn($device['token'], $returnOnePayload)
            ->assertOk()
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.credit_note.adjustment_amount', '20.00')
            ->assertJsonPath('results.0.credit_note.subtotal', '100.00')
            ->assertJsonPath('results.0.credit_note.total', '120.00')
            ->assertJsonPath('results.0.credit_note.refund_amount', '120.00');

        $firstNote = CreditNote::query()->where('uuid', $returnOneUuid)->firstOrFail();
        $this->assertEquals(20, (float) $firstNote->adjustment_amount);
        $this->assertEquals(120, (float) $firstNote->refund_amount);
        $session->refresh();
        $this->assertEquals(620, (float) app(CashSessionManager::class)->expectedAmount($session));

        $duplicate = $this->pushReturn($device['token'], $returnOnePayload);
        $duplicate->assertOk()
            ->assertJsonPath('results.0.status', 'duplicate')
            ->assertJsonPath('results.0.credit_note.refund_amount', '120.00');
        $this->assertSame(1, CreditNote::query()->where('uuid', $returnOneUuid)->count());
        $session->refresh();
        $this->assertEquals(620, (float) app(CashSessionManager::class)->expectedAmount($session));

        $returnTwoUuid = (string) Str::uuid();
        $this->pushReturn($device['token'], [
            'uuid' => $returnTwoUuid,
            'sale_uuid' => $saleUuid,
            'cash_session_uuid' => $sessionUuid,
            'cashier_uuid' => $ownerMembership->uuid,
            'refund_method' => 'cash',
            'returned_at' => '2026-12-21T12:00:00-06:00',
            'items' => [['product_uuid' => $product->uuid, 'quantity' => '1']],
        ])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.credit_note.adjustment_amount', '20.00')
            ->assertJsonPath('results.0.credit_note.refund_amount', '120.00');

        $sale = Sale::query()->where('uuid', $saleUuid)->firstOrFail();
        $totalRefunded = (float) CreditNote::query()->where('sale_id', $sale->id)->sum('refund_amount');
        $totalAdjustmentRefunded = (float) CreditNote::query()->where('sale_id', $sale->id)->sum('adjustment_amount');
        $this->assertEquals(240, $totalRefunded);
        $this->assertEquals((float) $sale->total, $totalRefunded);
        $this->assertEquals(40, $totalAdjustmentRefunded);

        $session->refresh();
        $this->assertEquals(500, (float) app(CashSessionManager::class)->expectedAmount($session));

        $this->get(route('tenant.credit-notes.show', $firstNote))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('creditNote.adjustment_amount', '20.00')
                ->where('creditNote.refund_amount', '120.00'));

        $this->get(route('tenant.reports.index', ['from' => '2026-12-21', 'to' => '2026-12-21']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.summary.sales_count', 1)
                ->where('report.summary.gross_sales', '240.00')
                ->where('report.summary.adjustment_total', '40.00')
                ->where('report.summary.returns_count', 2)
                ->where('report.summary.returns_total', '240.00')
                ->where('report.summary.returns_adjustment_total', '40.00')
                ->where('report.summary.net_adjustment', '0.00')
                ->where('report.summary.net_subtotal', '0.00')
                ->where('report.summary.net_sales', '0.00')
                ->where('report.summary.gross_profit', '0.00'));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createProduct(array $attributes = []): Product
    {
        return $this->tenant->products()->create(array_merge([
            'name' => 'Producto ajuste',
            'sku' => 'AJU-'.Str::upper(Str::random(6)),
            'unit' => 'unit',
            'price' => 100,
            'cost' => 0,
            'track_stock' => false,
            'is_active' => true,
        ], $attributes));
    }

    /**
     * @return array{device: PosDevice, token: string}
     */
    private function createDevice(string $name = 'Caja Ajustes'): array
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
     * @param  array<string, mixed>  $return
     */
    private function pushReturn(string $token, array $return)
    {
        return $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('api.pos.sync.returns'), ['returns' => [$return]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function adjustedSalePayload(
        string $uuid,
        int $number,
        string $productUuid,
        ?string $cashierUuid,
        string $adjustment,
        string $paymentAmount,
    ): array {
        $total = number_format(round(100 + (float) $adjustment, 2), 2, '.', '');

        return [
            'uuid' => $uuid,
            'series' => 'POS',
            'number' => $number,
            'sold_at' => '2026-12-21T10:00:00-06:00',
            'cashier_uuid' => $cashierUuid,
            'adjustment_amount' => $adjustment,
            'items' => [[
                'product_uuid' => $productUuid,
                'quantity' => '1',
                'unit_price' => '100.00',
                'tax_rate' => '0',
                'tax_included' => false,
            ]],
            'payments' => [['method' => 'cash', 'amount' => $paymentAmount]],
            'totals' => ['subtotal' => '100.00', 'tax_total' => '0.00', 'total' => $total],
        ];
    }
}
