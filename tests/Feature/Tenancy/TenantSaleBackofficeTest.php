<?php

namespace Tests\Feature\Tenancy;

use App\Enums\SaleStatus;
use App\Models\PosDevice;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TenantSaleBackofficeTest extends TestCase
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
        $this->owner = User::factory()->create();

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

    public function test_sales_index_renders_and_filters_by_status_device_and_date(): void
    {
        $device = $this->createDevice('Caja 1');

        $accepted = $this->createSale([
            'number' => 1,
            'status' => SaleStatus::Accepted,
            'pos_device_id' => $device->id,
            'sold_at' => '2026-02-10 10:00:00',
        ]);

        $needsReview = $this->createSale([
            'number' => 2,
            'status' => SaleStatus::NeedsReview,
            'review_reasons' => ['insufficient_stock'],
            'sold_at' => '2026-01-10 10:00:00',
        ]);

        $this->get(route('tenant.sales.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/sales/index')
                ->has('sales.data', 2)
                ->where('reviewCount', 1)
                ->where('sales.data.0.id', $accepted->id));

        $this->get(route('tenant.sales.index', ['status' => 'needs_review']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('sales.data', 1)
                ->where('sales.data.0.id', $needsReview->id)
                ->has('sales.data.0.review_reasons', 1)
                ->where('sales.data.0.review_reasons.0', 'insufficient_stock'));

        $this->get(route('tenant.sales.index', ['device_id' => $device->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('sales.data', 1)
                ->where('sales.data.0.id', $accepted->id)
                ->where('sales.data.0.device', 'Caja 1'));

        $this->get(route('tenant.sales.index', ['from' => '2026-02-01', 'to' => '2026-02-28']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('sales.data', 1)
                ->where('sales.data.0.id', $accepted->id));

        $this->get(route('tenant.sales.index', ['status' => 'inventado', 'from' => 'no-es-fecha']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('sales.data', 2)
                ->where('filters.status', null)
                ->where('filters.from', null));
    }

    public function test_sale_show_renders_items_and_payments(): void
    {
        $sale = $this->createSale([
            'status' => SaleStatus::NeedsReview,
            'review_reasons' => ['insufficient_stock', 'totals_mismatch'],
        ]);

        $sale->items()->create([
            'tenant_id' => $this->tenant->id,
            'product_uuid' => (string) Str::uuid(),
            'product_name' => 'Producto vendido',
            'sku' => 'VEN-1',
            'quantity' => 2,
            'unit_price' => 100,
            'tax_rate' => 16,
            'tax_included' => false,
            'line_subtotal' => 200,
            'line_tax' => 32,
            'line_total' => 232,
        ]);

        $sale->payments()->create([
            'tenant_id' => $this->tenant->id,
            'method' => 'cash',
            'amount' => 232,
            'reference' => null,
        ]);

        $this->get(route('tenant.sales.show', $sale))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/sales/show')
                ->where('sale.id', $sale->id)
                ->where('sale.folio', $sale->folio())
                ->where('sale.status', 'needs_review')
                ->has('sale.items', 1)
                ->where('sale.items.0.product_name', 'Producto vendido')
                ->has('sale.payments', 1)
                ->where('sale.payments.0.method', 'cash')
                ->has('sale.review_reasons', 2)
                ->where('sale.review_reasons.0', 'insufficient_stock')
                ->where('sale.review_reasons.1', 'totals_mismatch'));
    }

    public function test_sale_show_keeps_structured_review_reasons_for_the_frontend(): void
    {
        $sale = $this->createSale([
            'status' => SaleStatus::NeedsReview,
            'review_reasons' => [
                [
                    'type' => 'totals_mismatch',
                    'field' => 'total',
                    'client' => '400.00',
                    'server' => '348.00',
                ],
                [
                    'type' => 'payments_mismatch',
                    'client' => '100.00',
                    'server' => '348.00',
                ],
            ],
        ]);

        $this->get(route('tenant.sales.show', $sale))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/sales/show')
                ->has('sale.review_reasons', 2)
                ->where('sale.review_reasons.0.type', 'totals_mismatch')
                ->where('sale.review_reasons.0.client', '400.00')
                ->where('sale.review_reasons.1.type', 'payments_mismatch')
                ->where('sale.review_reasons.1.server', '348.00'));
    }

    public function test_marking_a_sale_reviewed_updates_status_and_audit(): void
    {
        $sale = $this->createSale([
            'status' => SaleStatus::NeedsReview,
            'review_reasons' => ['insufficient_stock'],
        ]);

        $this->from(route('tenant.sales.show', $sale))
            ->post(route('tenant.sales.review', $sale))
            ->assertRedirect(route('tenant.sales.show', $sale))
            ->assertSessionHas('success');

        $sale->refresh();

        $this->assertSame(SaleStatus::Accepted, $sale->status);
        $this->assertNotNull($sale->reviewed_at);
        $this->assertSame($this->owner->id, $sale->reviewed_by);

        $reviewedAt = $sale->reviewed_at->toIso8601String();

        $this->from(route('tenant.sales.show', $sale))
            ->post(route('tenant.sales.review', $sale))
            ->assertSessionHas('error');

        $sale->refresh();

        $this->assertSame(SaleStatus::Accepted, $sale->status);
        $this->assertSame($reviewedAt, $sale->reviewed_at->toIso8601String());
    }

    public function test_reviewing_an_already_accepted_sale_is_rejected(): void
    {
        $sale = $this->createSale(['status' => SaleStatus::Accepted]);

        $this->from(route('tenant.sales.show', $sale))
            ->post(route('tenant.sales.review', $sale))
            ->assertSessionHas('error');

        $this->assertNull($sale->fresh()->reviewed_at);
    }

    public function test_sales_are_isolated_between_tenants(): void
    {
        $other = Tenant::factory()->create();
        app(TenantProvisioner::class)->provision($other);
        $otherSale = Sale::query()->create([
            'tenant_id' => $other->id,
            'uuid' => (string) Str::uuid(),
            'branch_id' => $other->branches()->firstOrFail()->id,
            'warehouse_id' => $other->warehouses()->firstOrFail()->id,
            'series' => 'POS',
            'number' => 1,
            'status' => SaleStatus::Accepted,
            'subtotal' => 100,
            'tax_total' => 16,
            'total' => 116,
            'sold_at' => now(),
        ]);

        $this->createSale(['number' => 2]);

        $this->get(route('tenant.sales.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('sales.data', 1));

        $this->get(route('tenant.sales.show', $otherSale))->assertNotFound();
        $this->from(route('tenant.sales.show', $otherSale))
            ->post(route('tenant.sales.review', $otherSale))
            ->assertNotFound();
    }

    private function createDevice(string $name): PosDevice
    {
        return PosDevice::query()->create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branchId,
            'warehouse_id' => $this->warehouseId,
            'name' => $name,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createSale(array $overrides = []): Sale
    {
        static $nextNumber = 100;

        return Sale::query()->create(array_merge([
            'tenant_id' => $this->tenant->id,
            'uuid' => (string) Str::uuid(),
            'branch_id' => $this->branchId,
            'warehouse_id' => $this->warehouseId,
            'series' => 'POS',
            'number' => $nextNumber++,
            'status' => SaleStatus::Accepted,
            'subtotal' => 100,
            'tax_total' => 16,
            'total' => 116,
            'sold_at' => '2026-02-10 10:00:00',
            'synced_at' => '2026-02-10 10:05:00',
        ], $overrides));
    }
}
