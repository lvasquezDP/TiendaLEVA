<?php

namespace Tests\Feature\Tenancy;

use App\Enums\PurchaseStatus;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PurchasePaymentTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private Supplier $supplier;

    private Warehouse $warehouse;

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
        $this->warehouse = $this->tenant->warehouses()->firstOrFail();
        $this->supplier = $this->tenant->suppliers()->create([
            'name' => 'Proveedor Uno',
            'is_active' => true,
        ]);

        $this->actingAs($this->owner);
        $this->withHeader('X-Tenant', $this->tenant->slug);
    }

    public function test_registers_partial_and_full_payments_and_shows_balance_in_purchase_detail(): void
    {
        $purchase = $this->createPurchase(PurchaseStatus::Received, 238, 'FAC-001');

        $this->get(route('tenant.purchases.show', $purchase))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/purchases/show')
                ->where('purchase.paid_total', '0.00')
                ->where('purchase.balance_total', '238.00')
                ->has('purchase.payments', 0)
                ->where('paymentMethods.transfer', 'Transferencia')
                ->where('paymentMethods.check', 'Cheque'));

        $this->from(route('tenant.purchases.show', $purchase))
            ->post(route('tenant.purchases.payments.store', $purchase), [
                'amount' => '100.00',
                'method' => 'transfer',
                'paid_at' => '2026-02-10',
                'reference' => 'TRF-1',
                'notes' => 'Anticipo',
            ])
            ->assertRedirect(route('tenant.purchases.show', $purchase))
            ->assertSessionHas('success');

        $first = PurchasePayment::query()->firstOrFail();
        $this->assertSame($this->tenant->id, $first->tenant_id);
        $this->assertSame($purchase->id, $first->purchase_id);
        $this->assertEquals(100, (float) $first->amount);
        $this->assertSame('transfer', $first->method);
        $this->assertSame('TRF-1', $first->reference);
        $this->assertSame('Anticipo', $first->notes);
        $this->assertSame('2026-02-10', $first->paid_at?->toDateString());
        $this->assertSame($this->owner->id, $first->created_by);
        $this->assertSame('Dueño Uno', $first->created_by_name);

        $this->get(route('tenant.purchases.show', $purchase))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('purchase.paid_total', '100.00')
                ->where('purchase.balance_total', '138.00')
                ->has('purchase.payments', 1)
                ->where('purchase.payments.0.amount', '100.00')
                ->where('purchase.payments.0.method', 'transfer')
                ->where('purchase.payments.0.method_label', 'Transferencia')
                ->where('purchase.payments.0.reference', 'TRF-1')
                ->where('purchase.payments.0.paid_at', '2026-02-10')
                ->where('purchase.payments.0.created_by', 'Dueño Uno'));

        $this->from(route('tenant.purchases.show', $purchase))
            ->post(route('tenant.purchases.payments.store', $purchase), [
                'amount' => '138.00',
                'method' => 'cash',
                'paid_at' => '2026-02-11',
            ])
            ->assertRedirect(route('tenant.purchases.show', $purchase))
            ->assertSessionHas('success');

        $this->get(route('tenant.purchases.show', $purchase))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('purchase.paid_total', '238.00')
                ->where('purchase.balance_total', '0.00')
                ->has('purchase.payments', 2));

        $this->from(route('tenant.purchases.show', $purchase))
            ->post(route('tenant.purchases.payments.store', $purchase), [
                'amount' => '1.00',
                'method' => 'cash',
                'paid_at' => '2026-02-12',
            ])
            ->assertSessionHasErrors('amount');

        $this->assertSame(2, PurchasePayment::query()->count());
    }

    public function test_validates_payments_status_permissions_and_tenant_isolation(): void
    {
        $otherTenant = Tenant::factory()->create();
        $otherOwner = User::factory()->create();
        $otherTenant->memberships()->create(['user_id' => $otherOwner->id, 'role' => 'owner']);
        app(TenantProvisioner::class)->provision($otherTenant);
        $otherSupplier = $otherTenant->suppliers()->create(['name' => 'Proveedor Ajeno', 'is_active' => true]);
        $otherPurchase = Purchase::query()->create([
            'tenant_id' => $otherTenant->id,
            'supplier_id' => $otherSupplier->id,
            'warehouse_id' => $otherTenant->warehouses()->firstOrFail()->id,
            'user_id' => $otherOwner->id,
            'status' => PurchaseStatus::Received,
            'document_number' => 'AJENA-1',
            'purchased_at' => '2026-02-01',
            'received_at' => '2026-02-02 10:00:00',
            'subtotal' => 100,
            'tax_total' => 16,
            'total' => 116,
        ]);

        $draft = $this->createPurchase(PurchaseStatus::Draft, 238, 'BOR-1');

        $this->from(route('tenant.purchases.show', $draft))
            ->post(route('tenant.purchases.payments.store', $draft), [
                'amount' => '50.00',
                'method' => 'transfer',
                'paid_at' => '2026-02-10',
            ])
            ->assertSessionHasErrors('amount');
        $this->assertSame(0, PurchasePayment::query()->count());

        $received = $this->createPurchase(PurchaseStatus::Received, 238, 'FAC-001');

        $this->from(route('tenant.purchases.show', $received))
            ->post(route('tenant.purchases.payments.store', $received), [
                'amount' => '0',
                'method' => 'transfer',
                'paid_at' => '2026-02-10',
            ])
            ->assertSessionHasErrors('amount');

        $this->from(route('tenant.purchases.show', $received))
            ->post(route('tenant.purchases.payments.store', $received), [
                'amount' => '50.00',
                'method' => 'cripto',
                'paid_at' => '2026-02-10',
            ])
            ->assertSessionHasErrors('method');

        $this->from(route('tenant.purchases.show', $received))
            ->post(route('tenant.purchases.payments.store', $received), [
                'amount' => '50.00',
                'method' => 'transfer',
                'paid_at' => 'fecha-invalida',
            ])
            ->assertSessionHasErrors('paid_at');

        $this->from(route('tenant.purchases.show', $received))
            ->post(route('tenant.purchases.payments.store', $received), [
                'amount' => '239.00',
                'method' => 'transfer',
                'paid_at' => '2026-02-10',
            ])
            ->assertSessionHasErrors('amount');

        $this->assertSame(0, PurchasePayment::query()->count());

        $cashier = User::factory()->create();
        $this->tenant->memberships()->create(['user_id' => $cashier->id, 'role' => 'cashier']);
        $this->actingAs($cashier)
            ->post(route('tenant.purchases.payments.store', $received), [
                'amount' => '50.00',
                'method' => 'transfer',
                'paid_at' => '2026-02-10',
            ])
            ->assertForbidden();

        $this->actingAs($this->owner)
            ->get(route('tenant.purchases.show', $otherPurchase))
            ->assertNotFound();
        $this->actingAs($this->owner)
            ->post(route('tenant.purchases.payments.store', $otherPurchase), [
                'amount' => '50.00',
                'method' => 'transfer',
                'paid_at' => '2026-02-10',
            ])
            ->assertNotFound();

        $this->assertSame(0, PurchasePayment::query()->count());
    }

    private function createPurchase(PurchaseStatus $status, float $total, string $documentNumber): Purchase
    {
        return Purchase::query()->create([
            'tenant_id' => $this->tenant->id,
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'user_id' => $this->owner->id,
            'status' => $status,
            'document_number' => $documentNumber,
            'purchased_at' => '2026-02-05',
            'received_at' => $status === PurchaseStatus::Received ? '2026-02-06 10:00:00' : null,
            'subtotal' => round($total / 1.16, 2),
            'tax_total' => round($total - round($total / 1.16, 2), 2),
            'total' => $total,
        ]);
    }
}
