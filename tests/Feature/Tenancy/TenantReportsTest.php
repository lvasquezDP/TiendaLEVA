<?php

namespace Tests\Feature\Tenancy;

use App\Enums\CashSessionStatus;
use App\Enums\SaleStatus;
use App\Models\CashSession;
use App\Models\CreditNote;
use App\Models\PosDevice;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TenantReportsTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private int $branchId;

    private int $warehouseId;

    private int $secondBranchId;

    private int $secondWarehouseId;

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

        $secondBranch = $this->tenant->branches()->create(['name' => 'Sucursal Norte']);
        $this->secondBranchId = $secondBranch->id;
        $this->secondWarehouseId = $this->tenant->warehouses()->create([
            'branch_id' => $secondBranch->id,
            'name' => 'Almacén Norte',
        ])->id;

        $this->actingAs($this->owner);
        $this->withHeader('X-Tenant', $this->tenant->slug);
    }

    public function test_reports_page_renders_sales_profit_products_cashiers_and_cash_sessions(): void
    {
        $cashier = User::factory()->create(['name' => 'Cajera Ana']);
        $cashierMembership = $this->tenant->memberships()->create([
            'user_id' => $cashier->id,
            'role' => 'cashier',
        ]);

        $productA = $this->createProduct('Cafe molido', 'CAF-1', 100, 60);
        $productB = $this->createProduct('Te verde', 'TE-1', 50, 20);

        $deviceA = $this->createDevice('Caja A', $this->branchId, $this->warehouseId);
        $deviceB = $this->createDevice('Caja Norte', $this->secondBranchId, $this->secondWarehouseId);

        $closedSession = CashSession::query()->create([
            'tenant_id' => $this->tenant->id,
            'uuid' => (string) Str::uuid(),
            'branch_id' => $this->branchId,
            'warehouse_id' => $this->warehouseId,
            'pos_device_id' => $deviceA->id,
            'status' => CashSessionStatus::Closed,
            'opening_amount' => 500,
            'expected_amount' => 600,
            'counted_amount' => 590,
            'difference' => -10,
            'opened_at' => '2026-02-10 08:00:00',
            'closed_at' => '2026-02-10 20:00:00',
            'opened_by_name' => 'Cajera Ana',
            'closed_by_name' => 'Cajera Ana',
        ]);

        $openSession = CashSession::query()->create([
            'tenant_id' => $this->tenant->id,
            'uuid' => (string) Str::uuid(),
            'branch_id' => $this->secondBranchId,
            'warehouse_id' => $this->secondWarehouseId,
            'pos_device_id' => $deviceB->id,
            'status' => CashSessionStatus::Open,
            'opening_amount' => 200,
            'opened_at' => '2026-02-15 09:00:00',
            'opened_by_name' => 'Dueño Uno',
        ]);

        $saleOne = $this->createSale([
            'number' => 1,
            'branch_id' => $this->branchId,
            'warehouse_id' => $this->warehouseId,
            'pos_device_id' => $deviceA->id,
            'cash_session_id' => $closedSession->id,
            'cashier_membership_id' => $cashierMembership->id,
            'cashier_uuid' => $cashierMembership->uuid,
            'cashier_name' => 'Cajera Ana',
            'status' => SaleStatus::Accepted,
            'subtotal' => 180,
            'discount_total' => 20,
            'tax_total' => 28.80,
            'total' => 208.80,
            'tip_amount' => 20,
            'sold_at' => '2026-02-10 10:00:00',
        ]);
        $saleOneItem = $this->createSaleItem($saleOne, $productA, [
            'quantity' => 2,
            'unit_price' => 100,
            'unit_cost' => 60,
            'discount_type' => 'percent',
            'discount_value' => 10,
            'discount_amount' => 20,
            'discount_reason' => 'Promo mostrador',
            'tax_rate' => 16,
            'line_subtotal' => 180,
            'line_tax' => 28.80,
            'line_total' => 208.80,
        ]);
        $saleOne->payments()->create([
            'tenant_id' => $this->tenant->id,
            'method' => 'cash',
            'amount' => 228.80,
            'reference' => null,
        ]);

        $saleTwo = $this->createSale([
            'number' => 2,
            'branch_id' => $this->branchId,
            'warehouse_id' => $this->warehouseId,
            'pos_device_id' => $deviceA->id,
            'cash_session_id' => $closedSession->id,
            'cashier_membership_id' => $cashierMembership->id,
            'cashier_uuid' => $cashierMembership->uuid,
            'cashier_name' => 'Cajera Ana',
            'status' => SaleStatus::Accepted,
            'subtotal' => 50,
            'discount_total' => 0,
            'tax_total' => 0,
            'total' => 50,
            'tip_amount' => 0,
            'sold_at' => '2026-02-12 11:00:00',
        ]);
        $this->createSaleItem($saleTwo, $productB, [
            'quantity' => 1,
            'unit_price' => 50,
            'unit_cost' => 20,
            'tax_rate' => 0,
            'line_subtotal' => 50,
            'line_tax' => 0,
            'line_total' => 50,
        ]);
        $saleTwo->payments()->create([
            'tenant_id' => $this->tenant->id,
            'method' => 'card',
            'amount' => 50,
            'reference' => null,
        ]);

        $saleThree = $this->createSale([
            'number' => 3,
            'branch_id' => $this->secondBranchId,
            'warehouse_id' => $this->secondWarehouseId,
            'pos_device_id' => $deviceB->id,
            'cash_session_id' => $openSession->id,
            'cashier_membership_id' => null,
            'cashier_uuid' => null,
            'cashier_name' => null,
            'status' => SaleStatus::NeedsReview,
            'review_reasons' => ['insufficient_stock'],
            'subtotal' => 100,
            'discount_total' => 0,
            'tax_total' => 0,
            'total' => 100,
            'tip_amount' => 0,
            'sold_at' => '2026-02-15 12:00:00',
        ]);
        $this->createSaleItem($saleThree, $productA, [
            'quantity' => 1,
            'unit_price' => 100,
            'unit_cost' => 60,
            'tax_rate' => 0,
            'line_subtotal' => 100,
            'line_tax' => 0,
            'line_total' => 100,
        ]);
        $saleThree->payments()->create([
            'tenant_id' => $this->tenant->id,
            'method' => 'cash',
            'amount' => 100,
            'reference' => null,
        ]);

        $creditNote = CreditNote::query()->create([
            'tenant_id' => $this->tenant->id,
            'uuid' => (string) Str::uuid(),
            'series' => 'NC',
            'number' => 1,
            'sale_id' => $saleOne->id,
            'branch_id' => $this->branchId,
            'warehouse_id' => $this->warehouseId,
            'cashier_membership_id' => $cashierMembership->id,
            'cashier_uuid' => $cashierMembership->uuid,
            'cashier_name' => 'Cajera Ana',
            'created_by' => $this->owner->id,
            'created_by_name' => $this->owner->name,
            'source' => 'backoffice',
            'refund_method' => 'cash',
            'subtotal' => 90,
            'tax_total' => 14.40,
            'total' => 104.40,
            'refund_amount' => 104.40,
            'returned_at' => '2026-02-18 12:00:00',
        ]);
        $creditNote->items()->create([
            'tenant_id' => $this->tenant->id,
            'sale_item_id' => $saleOneItem->id,
            'product_id' => $productA->id,
            'product_uuid' => $productA->uuid,
            'product_name' => $productA->name,
            'sku' => $productA->sku,
            'quantity' => 1,
            'unit_price' => 100,
            'discount_amount' => 10,
            'tax_rate' => 16,
            'tax_included' => false,
            'line_subtotal' => 90,
            'line_tax' => 14.40,
            'line_total' => 104.40,
        ]);

        $this->get(route('tenant.reports.index', ['from' => '2026-02-01', 'to' => '2026-02-28']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/reports/index')
                ->where('filters.from', '2026-02-01')
                ->where('filters.to', '2026-02-28')
                ->where('filters.branch_id', null)
                ->where('report.summary.sales_count', 3)
                ->where('report.summary.sales_needs_review_count', 1)
                ->where('report.summary.subtotal', '330.00')
                ->where('report.summary.discount_total', '20.00')
                ->where('report.summary.tax_total', '28.80')
                ->where('report.summary.gross_sales', '358.80')
                ->where('report.summary.tip_total', '20.00')
                ->where('report.summary.returns_count', 1)
                ->where('report.summary.returns_subtotal', '90.00')
                ->where('report.summary.returns_tax_total', '14.40')
                ->where('report.summary.returns_total', '104.40')
                ->where('report.summary.net_subtotal', '240.00')
                ->where('report.summary.net_sales', '254.40')
                ->where('report.summary.cost_total', '200.00')
                ->where('report.summary.returns_cost_total', '60.00')
                ->where('report.summary.net_cost', '140.00')
                ->where('report.summary.gross_profit', '100.00')
                ->where('report.summary.margin_percent', '41.67')
                ->where('report.summary.average_ticket', '119.60')
                ->has('report.daily_sales', 4)
                ->where('report.daily_sales.0.date', '2026-02-10')
                ->where('report.daily_sales.0.sales_count', 1)
                ->where('report.daily_sales.0.gross_sales', '208.80')
                ->where('report.daily_sales.0.net_sales', '208.80')
                ->where('report.daily_sales.3.date', '2026-02-18')
                ->where('report.daily_sales.3.returns_total', '104.40')
                ->where('report.daily_sales.3.net_sales', '-104.40')
                ->has('report.payment_methods', 2)
                ->where('report.payment_methods.0.method', 'cash')
                ->where('report.payment_methods.0.collected', '328.80')
                ->where('report.payment_methods.0.refunded', '104.40')
                ->where('report.payment_methods.0.net', '224.40')
                ->where('report.payment_methods.1.method', 'card')
                ->where('report.payment_methods.1.collected', '50.00')
                ->where('report.payment_methods.1.net', '50.00')
                ->where('report.products.total_count', 2)
                ->where('report.products.rows.0.product_name', 'Cafe molido')
                ->where('report.products.rows.0.quantity_sold', '3.000')
                ->where('report.products.rows.0.quantity_returned', '1.000')
                ->where('report.products.rows.0.net_quantity', '2.000')
                ->where('report.products.rows.0.net_revenue', '190.00')
                ->where('report.products.rows.0.net_cost', '120.00')
                ->where('report.products.rows.0.profit', '70.00')
                ->where('report.products.rows.1.product_name', 'Te verde')
                ->where('report.products.rows.1.net_quantity', '1.000')
                ->where('report.products.rows.1.profit', '30.00')
                ->has('report.cashiers', 2)
                ->where('report.cashiers.0.cashier_name', 'Cajera Ana')
                ->where('report.cashiers.0.sales_count', 2)
                ->where('report.cashiers.0.gross_sales', '258.80')
                ->where('report.cashiers.0.returns_count', 1)
                ->where('report.cashiers.0.returns_total', '104.40')
                ->where('report.cashiers.0.net_sales', '154.40')
                ->where('report.cashiers.0.average_ticket', '129.40')
                ->where('report.cashiers.1.cashier_name', 'Sin cajero')
                ->where('report.cashiers.1.sales_count', 1)
                ->where('report.cashiers.1.net_sales', '100.00')
                ->where('report.cash_sessions.summary.sessions_count', 2)
                ->where('report.cash_sessions.summary.open_count', 1)
                ->where('report.cash_sessions.summary.closed_count', 1)
                ->where('report.cash_sessions.summary.difference_count', 1)
                ->where('report.cash_sessions.summary.opening_total', '700.00')
                ->where('report.cash_sessions.summary.expected_total', '900.00')
                ->where('report.cash_sessions.summary.counted_total', '590.00')
                ->where('report.cash_sessions.summary.difference_total', '-10.00')
                ->has('report.cash_sessions.rows', 2)
                ->where('report.cash_sessions.rows.0.status', 'open')
                ->where('report.cash_sessions.rows.0.expected_amount', '300.00')
                ->where('report.cash_sessions.rows.0.counted_amount', null)
                ->where('report.cash_sessions.rows.1.status', 'closed')
                ->where('report.cash_sessions.rows.1.expected_amount', '600.00')
                ->where('report.cash_sessions.rows.1.counted_amount', '590.00')
                ->where('report.cash_sessions.rows.1.difference', '-10.00'));

        $this->get(route('tenant.reports.index', [
            'from' => '2026-02-01',
            'to' => '2026-02-28',
            'branch_id' => $this->secondBranchId,
        ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.branch_id', $this->secondBranchId)
                ->where('report.summary.sales_count', 1)
                ->where('report.summary.gross_sales', '100.00')
                ->where('report.summary.net_sales', '100.00')
                ->where('report.summary.gross_profit', '40.00')
                ->where('report.summary.margin_percent', '40.00')
                ->has('report.products.rows', 1)
                ->where('report.products.rows.0.product_name', 'Cafe molido')
                ->where('report.products.rows.0.net_revenue', '100.00')
                ->where('report.products.rows.0.profit', '40.00')
                ->has('report.cashiers', 1)
                ->where('report.cashiers.0.cashier_name', 'Sin cajero')
                ->where('report.cash_sessions.summary.sessions_count', 1)
                ->where('report.cash_sessions.summary.open_count', 1)
                ->where('report.cash_sessions.summary.expected_total', '300.00'));

        $this->get(route('tenant.reports.index', ['from' => '2026-03-01', 'to' => '2026-03-31']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.summary.sales_count', 0)
                ->where('report.summary.gross_sales', '0.00')
                ->where('report.summary.net_sales', '0.00')
                ->where('report.products.total_count', 0)
                ->where('report.products.rows', [])
                ->where('report.cashiers', [])
                ->where('report.cash_sessions.summary.sessions_count', 0)
                ->where('report.daily_sales', []));
    }

    public function test_reports_are_isolated_between_tenants(): void
    {
        $ownProduct = $this->createProduct('Cafe molido', 'CAF-1', 80, 30);
        $ownSale = $this->createSale([
            'number' => 1,
            'branch_id' => $this->branchId,
            'warehouse_id' => $this->warehouseId,
            'status' => SaleStatus::Accepted,
            'subtotal' => 80,
            'tax_total' => 12.80,
            'total' => 92.80,
            'sold_at' => '2026-02-11 10:00:00',
        ]);
        $this->createSaleItem($ownSale, $ownProduct, [
            'quantity' => 1,
            'unit_price' => 80,
            'unit_cost' => 30,
            'tax_rate' => 16,
            'line_subtotal' => 80,
            'line_tax' => 12.80,
            'line_total' => 92.80,
        ]);

        $otherTenant = Tenant::factory()->create();
        app(TenantProvisioner::class)->provision($otherTenant);
        $otherBranchId = $otherTenant->branches()->firstOrFail()->id;
        $otherWarehouseId = $otherTenant->warehouses()->firstOrFail()->id;
        $otherProduct = $otherTenant->products()->create([
            'name' => 'Producto ajeno',
            'sku' => 'AJENO-1',
            'unit' => 'unit',
            'price' => 500,
            'cost' => 100,
            'track_stock' => false,
            'is_active' => true,
        ]);

        $otherSale = Sale::query()->create([
            'tenant_id' => $otherTenant->id,
            'uuid' => (string) Str::uuid(),
            'branch_id' => $otherBranchId,
            'warehouse_id' => $otherWarehouseId,
            'series' => 'POS',
            'number' => 1,
            'status' => SaleStatus::Accepted,
            'subtotal' => 500,
            'tax_total' => 0,
            'total' => 500,
            'sold_at' => '2026-02-11 11:00:00',
        ]);
        SaleItem::query()->create([
            'tenant_id' => $otherTenant->id,
            'sale_id' => $otherSale->id,
            'product_id' => $otherProduct->id,
            'product_uuid' => $otherProduct->uuid,
            'product_name' => $otherProduct->name,
            'sku' => $otherProduct->sku,
            'quantity' => 1,
            'unit_price' => 500,
            'unit_cost' => 100,
            'tax_rate' => 0,
            'tax_included' => false,
            'line_subtotal' => 500,
            'line_tax' => 0,
            'line_total' => 500,
        ]);
        $otherDevice = PosDevice::query()->create([
            'tenant_id' => $otherTenant->id,
            'branch_id' => $otherBranchId,
            'warehouse_id' => $otherWarehouseId,
            'name' => 'Caja ajena',
        ]);
        CashSession::query()->create([
            'tenant_id' => $otherTenant->id,
            'uuid' => (string) Str::uuid(),
            'branch_id' => $otherBranchId,
            'warehouse_id' => $otherWarehouseId,
            'pos_device_id' => $otherDevice->id,
            'status' => CashSessionStatus::Open,
            'opening_amount' => 999,
            'opened_at' => '2026-02-11 08:00:00',
        ]);

        $this->get(route('tenant.reports.index', ['from' => '2026-02-01', 'to' => '2026-02-28']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.summary.sales_count', 1)
                ->where('report.summary.gross_sales', '92.80')
                ->where('report.products.total_count', 1)
                ->where('report.products.rows.0.product_name', 'Cafe molido')
                ->where('report.cash_sessions.summary.sessions_count', 0)
                ->where('report.cash_sessions.rows', []));

        $this->assertNotNull($ownSale->fresh());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createProduct(string $name, string $sku, float $price, float $cost): Product
    {
        return $this->tenant->products()->create([
            'name' => $name,
            'sku' => $sku,
            'unit' => 'unit',
            'price' => $price,
            'cost' => $cost,
            'track_stock' => false,
            'is_active' => true,
        ]);
    }

    private function createDevice(string $name, int $branchId, int $warehouseId): PosDevice
    {
        return PosDevice::query()->create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'name' => $name,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createSale(array $overrides = []): Sale
    {
        return Sale::query()->create(array_merge([
            'tenant_id' => $this->tenant->id,
            'uuid' => (string) Str::uuid(),
            'branch_id' => $this->branchId,
            'warehouse_id' => $this->warehouseId,
            'series' => 'POS',
            'number' => 1,
            'status' => SaleStatus::Accepted,
            'subtotal' => 0,
            'discount_total' => 0,
            'tax_total' => 0,
            'total' => 0,
            'tip_amount' => 0,
            'sold_at' => '2026-02-10 10:00:00',
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createSaleItem(Sale $sale, Product $product, array $overrides = []): SaleItem
    {
        return SaleItem::query()->create(array_merge([
            'tenant_id' => $this->tenant->id,
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'product_uuid' => $product->uuid,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'quantity' => 1,
            'unit_price' => 0,
            'unit_cost' => 0,
            'discount_type' => null,
            'discount_value' => 0,
            'discount_amount' => 0,
            'discount_reason' => null,
            'tax_rate' => 0,
            'tax_included' => false,
            'line_subtotal' => 0,
            'line_tax' => 0,
            'line_total' => 0,
        ], $overrides));
    }
}
