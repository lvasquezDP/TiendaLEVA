<?php

namespace Tests\Feature\Tenancy;

use App\Enums\PurchaseStatus;
use App\Enums\SaleStatus;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\StockManager;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TenantAdvancedReportsTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private int $branchId;

    private Warehouse $warehouse;

    private int $secondBranchId;

    private Warehouse $secondWarehouse;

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
        $this->warehouse = $this->tenant->warehouses()->firstOrFail();

        $secondBranch = $this->tenant->branches()->create(['name' => 'Sucursal Norte']);
        $this->secondBranchId = $secondBranch->id;
        $this->secondWarehouse = $this->tenant->warehouses()->create([
            'branch_id' => $secondBranch->id,
            'name' => 'Almacén Norte',
        ]);

        $this->actingAs($this->owner);
        $this->withHeader('X-Tenant', $this->tenant->slug);
    }

    public function test_advanced_reports_show_inventory_valuation_and_estimated_rotation(): void
    {
        $productA = $this->createProduct('Cafe molido', 'CAF-1', 100, 60);
        $productB = $this->createProduct('Te verde', 'TE-1', 50, 20);
        $productC = $this->createProduct('Azucar', 'AZU-1', 40, 30);

        $stockManager = app(StockManager::class);
        $stockManager->recordInitial($productA, $this->warehouse, 10, 60, $this->owner);
        $stockManager->recordInitial($productA, $this->secondWarehouse, 5, 60, $this->owner);
        $stockManager->recordInitial($productB, $this->warehouse, 3, 20, $this->owner);
        $stockManager->recordInitial($productC, $this->warehouse, 2, 30, $this->owner, 5);

        $sale = Sale::query()->create([
            'tenant_id' => $this->tenant->id,
            'uuid' => (string) Str::uuid(),
            'branch_id' => $this->branchId,
            'warehouse_id' => $this->warehouse->id,
            'series' => 'POS',
            'number' => 1,
            'status' => SaleStatus::Accepted,
            'subtotal' => 120,
            'discount_total' => 0,
            'tax_total' => 0,
            'total' => 120,
            'tip_amount' => 0,
            'sold_at' => '2026-02-10 10:00:00',
            'synced_at' => '2026-02-10 10:00:01',
        ]);
        SaleItem::query()->create([
            'tenant_id' => $this->tenant->id,
            'sale_id' => $sale->id,
            'product_id' => $productA->id,
            'product_uuid' => $productA->uuid,
            'product_name' => $productA->name,
            'sku' => $productA->sku,
            'quantity' => 2,
            'unit_price' => 60,
            'unit_cost' => 60,
            'tax_rate' => 0,
            'tax_included' => false,
            'line_subtotal' => 120,
            'line_tax' => 0,
            'line_total' => 120,
        ]);

        $this->get(route('tenant.reports.index', ['from' => '2026-02-01', 'to' => '2026-02-28']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/reports/index')
                ->where('report.inventory.summary.products_count', 3)
                ->where('report.inventory.summary.total_units', '20.000')
                ->where('report.inventory.summary.total_value', '1020.00')
                ->where('report.inventory.summary.low_stock_count', 1)
                ->where('report.inventory.summary.cogs_net', '120.00')
                ->where('report.inventory.summary.rotation', '0.12')
                ->has('report.inventory.rows', 3)
                ->where('report.inventory.rows.0.product_name', 'Cafe molido')
                ->where('report.inventory.rows.0.quantity', '15.000')
                ->where('report.inventory.rows.0.unit_cost', '60.00')
                ->where('report.inventory.rows.0.value', '900.00')
                ->where('report.inventory.rows.0.warehouses_count', 2)
                ->where('report.inventory.rows.1.product_name', 'Te verde')
                ->where('report.inventory.rows.1.value', '60.00')
                ->where('report.inventory.rows.2.product_name', 'Azucar')
                ->where('report.inventory.rows.2.low_stock_count', 1));

        $this->get(route('tenant.reports.index', [
            'from' => '2026-02-01',
            'to' => '2026-02-28',
            'branch_id' => $this->branchId,
        ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.inventory.summary.products_count', 3)
                ->where('report.inventory.summary.total_units', '15.000')
                ->where('report.inventory.summary.total_value', '720.00')
                ->where('report.inventory.summary.low_stock_count', 1)
                ->where('report.inventory.summary.cogs_net', '120.00')
                ->where('report.inventory.summary.rotation', '0.17')
                ->where('report.inventory.rows.0.product_name', 'Cafe molido')
                ->where('report.inventory.rows.0.quantity', '10.000')
                ->where('report.inventory.rows.0.value', '600.00'));

        $this->get(route('tenant.reports.index', [
            'from' => '2026-02-01',
            'to' => '2026-02-28',
            'branch_id' => $this->secondBranchId,
        ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.inventory.summary.products_count', 1)
                ->where('report.inventory.summary.total_units', '5.000')
                ->where('report.inventory.summary.total_value', '300.00')
                ->where('report.inventory.summary.low_stock_count', 0)
                ->where('report.inventory.summary.cogs_net', '0.00')
                ->where('report.inventory.summary.rotation', '0.00')
                ->has('report.inventory.rows', 1)
                ->where('report.inventory.rows.0.value', '300.00'));
    }

    public function test_advanced_reports_show_purchases_payables_and_suppliers_without_cross_tenant_data(): void
    {
        $supplierOne = $this->createSupplier('Proveedor Uno');
        $supplierTwo = $this->createSupplier('Proveedor Dos');

        $purchaseOne = $this->createPurchase($supplierOne, $this->warehouse, PurchaseStatus::Received, 'FAC-001', '2026-02-05', 100, 16, 116, '2026-02-06 10:00:00');
        $this->createPurchase($supplierOne, $this->warehouse, PurchaseStatus::Draft, 'FAC-002', '2026-02-15', 50, 0, 50);
        $this->createPurchase($supplierTwo, $this->warehouse, PurchaseStatus::Canceled, 'FAC-003', '2026-02-20', 80, 0, 80);
        $purchaseFour = $this->createPurchase($supplierTwo, $this->secondWarehouse, PurchaseStatus::Received, 'FAC-004', '2026-02-22', 200, 32, 232, '2026-02-23 09:00:00');

        $this->createPayment($purchaseOne, 60, 'transfer', '2026-02-07', 'TRF-1');
        $this->createPayment($purchaseFour, 100, 'cash', '2026-02-24', null);

        $otherTenant = Tenant::factory()->create();
        app(TenantProvisioner::class)->provision($otherTenant);
        $otherSupplier = $otherTenant->suppliers()->create(['name' => 'Proveedor Ajeno', 'is_active' => true]);
        Purchase::query()->create([
            'tenant_id' => $otherTenant->id,
            'supplier_id' => $otherSupplier->id,
            'warehouse_id' => $otherTenant->warehouses()->firstOrFail()->id,
            'user_id' => $this->owner->id,
            'status' => PurchaseStatus::Received,
            'document_number' => 'AJENA-1',
            'purchased_at' => '2026-02-10',
            'received_at' => '2026-02-10 12:00:00',
            'subtotal' => 900,
            'tax_total' => 0,
            'total' => 900,
        ]);

        $this->get(route('tenant.reports.index', ['from' => '2026-02-01', 'to' => '2026-02-28']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.purchases.summary.purchases_count', 4)
                ->where('report.purchases.summary.received_count', 2)
                ->where('report.purchases.summary.draft_count', 1)
                ->where('report.purchases.summary.canceled_count', 1)
                ->where('report.purchases.summary.suppliers_count', 2)
                ->where('report.purchases.summary.received_subtotal', '300.00')
                ->where('report.purchases.summary.received_tax_total', '48.00')
                ->where('report.purchases.summary.received_total', '348.00')
                ->where('report.purchases.summary.received_paid_total', '160.00')
                ->where('report.purchases.summary.received_balance_total', '188.00')
                ->where('report.purchases.summary.draft_total', '50.00')
                ->where('report.purchases.summary.canceled_total', '80.00')
                ->where('report.purchases.summary.accounts_payable_total', '188.00')
                ->where('report.purchases.summary.payments_period_count', 2)
                ->where('report.purchases.summary.payments_period_total', '160.00')
                ->has('report.purchases.rows', 4)
                ->where('report.purchases.rows.0.document_number', 'FAC-004')
                ->where('report.purchases.rows.0.supplier', 'Proveedor Dos')
                ->where('report.purchases.rows.0.status_label', 'Recibida')
                ->where('report.purchases.rows.0.total', '232.00')
                ->where('report.purchases.rows.0.paid_total', '100.00')
                ->where('report.purchases.rows.0.balance_total', '132.00')
                ->where('report.purchases.rows.0.payment_status', 'partial')
                ->where('report.purchases.rows.0.payment_status_label', 'Pago parcial')
                ->where('report.purchases.rows.3.document_number', 'FAC-001')
                ->where('report.purchases.rows.3.paid_total', '60.00')
                ->where('report.purchases.rows.3.balance_total', '56.00')
                ->has('report.purchases.payments', 2)
                ->where('report.purchases.payments.0.document_number', 'FAC-004')
                ->where('report.purchases.payments.0.paid_at', '2026-02-24')
                ->where('report.purchases.payments.0.amount', '100.00')
                ->where('report.purchases.payments.0.method_label', 'Efectivo')
                ->where('report.purchases.payments.1.document_number', 'FAC-001')
                ->where('report.purchases.payments.1.amount', '60.00')
                ->where('report.purchases.payments.1.reference', 'TRF-1')
                ->where('report.purchases.payments.1.created_by', 'Dueño Uno')
                ->has('report.purchases.suppliers', 2)
                ->where('report.purchases.suppliers.0.supplier_name', 'Proveedor Dos')
                ->where('report.purchases.suppliers.0.purchases_count', 2)
                ->where('report.purchases.suppliers.0.received_count', 1)
                ->where('report.purchases.suppliers.0.received_total', '232.00')
                ->where('report.purchases.suppliers.0.received_paid_total', '100.00')
                ->where('report.purchases.suppliers.0.received_balance_total', '132.00')
                ->where('report.purchases.suppliers.0.canceled_total', '80.00')
                ->where('report.purchases.suppliers.0.last_purchase_at', '2026-02-22')
                ->where('report.purchases.suppliers.1.supplier_name', 'Proveedor Uno')
                ->where('report.purchases.suppliers.1.received_total', '116.00')
                ->where('report.purchases.suppliers.1.received_paid_total', '60.00')
                ->where('report.purchases.suppliers.1.received_balance_total', '56.00')
                ->where('report.purchases.suppliers.1.draft_total', '50.00')
                ->where('report.purchases.suppliers.1.last_purchase_at', '2026-02-15'));

        $this->get(route('tenant.reports.index', [
            'from' => '2026-02-01',
            'to' => '2026-02-28',
            'branch_id' => $this->branchId,
        ]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.purchases.summary.purchases_count', 3)
                ->where('report.purchases.summary.received_count', 1)
                ->where('report.purchases.summary.received_total', '116.00')
                ->where('report.purchases.summary.received_paid_total', '60.00')
                ->where('report.purchases.summary.received_balance_total', '56.00')
                ->where('report.purchases.summary.accounts_payable_total', '56.00')
                ->where('report.purchases.summary.payments_period_count', 1)
                ->where('report.purchases.summary.payments_period_total', '60.00')
                ->has('report.purchases.rows', 3)
                ->where('report.purchases.rows.0.document_number', 'FAC-003'));

        $this->get(route('tenant.reports.index', ['from' => '2026-02-10', 'to' => '2026-02-28']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.purchases.summary.purchases_count', 3)
                ->where('report.purchases.summary.received_count', 1)
                ->where('report.purchases.summary.received_total', '232.00')
                ->where('report.purchases.summary.received_paid_total', '100.00')
                ->where('report.purchases.summary.received_balance_total', '132.00')
                ->where('report.purchases.summary.accounts_payable_total', '132.00')
                ->where('report.purchases.summary.payments_period_count', 1)
                ->where('report.purchases.summary.payments_period_total', '100.00')
                ->has('report.purchases.rows', 3));
    }

    public function test_advanced_reports_export_csv_sections_and_reject_unknown_sections(): void
    {
        $product = $this->createProduct('Cafe molido', 'CAF-1', 100, 60);
        app(StockManager::class)->recordInitial($product, $this->warehouse, 4, 60, $this->owner, 5);
        $supplier = $this->createSupplier('Proveedor Uno');
        $purchase = $this->createPurchase($supplier, $this->warehouse, PurchaseStatus::Received, 'FAC-001', '2026-02-05', 100, 16, 116, '2026-02-06 10:00:00');
        $this->createPayment($purchase, 50, 'transfer', '2026-02-07', 'TRF-1', 'Anticipo');

        $query = ['from' => '2026-02-01', 'to' => '2026-02-28'];

        $inventory = $this->get(route('tenant.reports.export', ['section' => 'inventory'] + $query));
        $inventory->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('attachment; filename=reporte-inventory-2026-02-01-a-2026-02-28.csv', (string) $inventory->headers->get('Content-Disposition'));
        $inventoryCsv = $inventory->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $inventoryCsv);
        $this->assertStringContainsString('Producto,SKU,Cantidad,"Costo unitario",Valor,Almacenes,"Alertas stock bajo"', $inventoryCsv);
        $this->assertStringContainsString('"Cafe molido",CAF-1,4.000,60.00,240.00,1,1', $inventoryCsv);

        $purchases = $this->get(route('tenant.reports.export', ['section' => 'purchases'] + $query));
        $purchases->assertOk();
        $purchasesCsv = $purchases->streamedContent();
        $this->assertStringContainsString('Fecha,Documento,Proveedor,Almacén,Estado,Subtotal,Impuestos,Total,Pagado,Saldo,"Estado pago",Recibida', $purchasesCsv);
        $this->assertStringContainsString('2026-02-05,FAC-001,"Proveedor Uno","Almacén principal",Recibida,100.00,16.00,116.00,50.00,66.00,"Pago parcial",2026-02-06T10:00:00+00:00', $purchasesCsv);

        $suppliers = $this->get(route('tenant.reports.export', ['section' => 'suppliers'] + $query));
        $suppliers->assertOk();
        $this->assertStringContainsString('"Proveedor Uno",1,1,0,0,100.00,16.00,116.00,50.00,66.00,0.00,0.00,2026-02-05', $suppliers->streamedContent());

        $payments = $this->get(route('tenant.reports.export', ['section' => 'purchase_payments'] + $query));
        $payments->assertOk();
        $this->assertStringContainsString(
            '2026-02-07,"Compra #'.$purchase->id.'",FAC-001,"Proveedor Uno","Almacén principal",Transferencia,TRF-1,50.00,"Dueño Uno",Anticipo',
            $payments->streamedContent(),
        );

        $summary = $this->get(route('tenant.reports.export', ['section' => 'summary'] + $query));
        $summary->assertOk();
        $summaryCsv = $summary->streamedContent();
        $this->assertStringContainsString('Métrica,Valor', $summaryCsv);
        $this->assertStringContainsString('"Utilidad bruta",0.00', $summaryCsv);

        $excel = $this->get(route('tenant.reports.export', ['section' => 'inventory', 'format' => 'xls'] + $query));
        $excel->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.ms-excel; charset=UTF-8');
        $this->assertStringContainsString('attachment; filename="reporte-inventory-2026-02-01-a-2026-02-28.xls"', (string) $excel->headers->get('Content-Disposition'));
        $excelContent = $excel->getContent();
        $this->assertStringContainsString('<?mso-application progid="Excel.Sheet"?>', (string) $excelContent);
        $this->assertStringContainsString('<Data ss:Type="String">Cafe molido</Data>', (string) $excelContent);
        $this->assertStringContainsString('<Data ss:Type="Number">240.00</Data>', (string) $excelContent);

        $this->get(route('tenant.reports.export', ['section' => 'inventario'] + $query))->assertNotFound();
        $this->get(route('tenant.reports.export', ['section' => 'inventory', 'format' => 'pdf'] + $query))->assertNotFound();
    }

    private function createProduct(string $name, string $sku, float $price, float $cost): Product
    {
        return $this->tenant->products()->create([
            'name' => $name,
            'sku' => $sku,
            'unit' => 'unit',
            'price' => $price,
            'cost' => $cost,
            'track_stock' => true,
            'is_active' => true,
        ]);
    }

    private function createSupplier(string $name): Supplier
    {
        return $this->tenant->suppliers()->create([
            'name' => $name,
            'is_active' => true,
        ]);
    }

    private function createPurchase(
        Supplier $supplier,
        Warehouse $warehouse,
        PurchaseStatus $status,
        string $documentNumber,
        string $purchasedAt,
        float $subtotal,
        float $taxTotal,
        float $total,
        ?string $receivedAt = null,
    ): Purchase {
        return Purchase::query()->create([
            'tenant_id' => $this->tenant->id,
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'user_id' => $this->owner->id,
            'status' => $status,
            'document_number' => $documentNumber,
            'purchased_at' => $purchasedAt,
            'received_at' => $receivedAt,
            'subtotal' => $subtotal,
            'tax_total' => $taxTotal,
            'total' => $total,
        ]);
    }

    private function createPayment(
        Purchase $purchase,
        float $amount,
        string $method,
        string $paidAt,
        ?string $reference = null,
        ?string $notes = null,
    ): PurchasePayment {
        return PurchasePayment::query()->create([
            'tenant_id' => $this->tenant->id,
            'purchase_id' => $purchase->id,
            'amount' => $amount,
            'method' => $method,
            'reference' => $reference,
            'notes' => $notes,
            'paid_at' => $paidAt,
            'created_by' => $this->owner->id,
            'created_by_name' => $this->owner->name,
        ]);
    }
}
