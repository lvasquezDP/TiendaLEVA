<?php

namespace Tests\Feature\Tenancy;

use App\Models\CreditNote;
use App\Models\PosDevice;
use App\Models\Sale;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Inventory\StockManager;
use App\Services\Pos\PosDeviceManager;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CreditNoteTest extends TestCase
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

    public function test_backoffice_partial_return_restocks_stock_and_creates_credit_note(): void
    {
        $product = $this->createProduct(['price' => 100, 'cost' => 60, 'track_stock' => true]);
        app(StockManager::class)->recordInitial($product, $this->warehouse(), 10, 60);

        $device = $this->createDevice();
        $this->claimRange($device['token'], 2);
        $sale = $this->pushSale($device['token'], [
            'saleUuid' => (string) Str::uuid(),
            'number' => 1,
            'productUuid' => $product->uuid,
            'quantity' => '3',
            'unitPrice' => '100.00',
            'taxRate' => '16.00',
            'payments' => [['method' => 'cash', 'amount' => '348.00']],
        ]);

        $this->assertSame(7.0, (float) $this->stockQuantity($product->id));
        $saleItem = $sale->items()->firstOrFail();

        $this->post(route('tenant.sales.returns.store', $sale), [
            'refund_method' => 'cash',
            'notes' => 'Producto dañado',
            'items' => [
                ['sale_item_id' => $saleItem->id, 'quantity' => '1'],
            ],
        ])->assertRedirect();

        $creditNote = CreditNote::query()->where('sale_id', $sale->id)->firstOrFail();
        $this->assertSame('NC', $creditNote->series);
        $this->assertSame(1, $creditNote->number);
        $this->assertSame('NC-1', $creditNote->folio());
        $this->assertSame('backoffice', $creditNote->source);
        $this->assertSame('cash', $creditNote->refund_method);
        $this->assertEquals(100, (float) $creditNote->subtotal);
        $this->assertEquals(16, (float) $creditNote->tax_total);
        $this->assertEquals(116, (float) $creditNote->total);
        $this->assertEquals(116, (float) $creditNote->refund_amount);
        $this->assertSame('Producto dañado', $creditNote->notes);
        $this->assertSame($this->owner->id, $creditNote->created_by);
        $this->assertSame('Dueño Uno', $creditNote->created_by_name);
        $this->assertNotNull($creditNote->cashier_membership_id);
        $this->assertNull($creditNote->cash_session_id);

        $item = $creditNote->items()->firstOrFail();
        $this->assertEquals(1, (float) $item->quantity);
        $this->assertEquals(100, (float) $item->line_subtotal);
        $this->assertEquals(16, (float) $item->line_tax);
        $this->assertEquals(116, (float) $item->line_total);

        $this->assertSame(8.0, (float) $this->stockQuantity($product->id));

        $movement = StockMovement::query()
            ->where('reference_type', CreditNote::class)
            ->where('reference_id', $creditNote->id)
            ->firstOrFail();
        $this->assertSame(StockMovement::TYPE_RETURN, $movement->type);
        $this->assertEquals(1, (float) $movement->quantity);
        $this->assertSame($this->owner->id, $movement->user_id);
        $this->assertSame('Devolución NC-1', $movement->notes);

        $this->get(route('tenant.sales.show', $sale))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/sales/show')
                ->where('sale.items.0.returned_quantity', 1)
                ->where('sale.items.0.returnable_quantity', 2)
                ->has('sale.credit_notes', 1)
                ->where('sale.credit_notes.0.folio', 'NC-1')
                ->where('canOverrideRefund', true));

        $this->get(route('tenant.credit-notes.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/credit-notes/index')
                ->has('creditNotes.data', 1)
                ->where('creditNotes.data.0.folio', 'NC-1')
                ->where('creditNotes.data.0.sale_folio', $sale->folio()));

        $this->get(route('tenant.credit-notes.show', $creditNote))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/credit-notes/show')
                ->where('creditNote.folio', 'NC-1')
                ->where('creditNote.sale.folio', $sale->folio())
                ->has('creditNote.items', 1)
                ->where('creditNote.items.0.product_name', $product->name));

        $this->post(route('tenant.sales.returns.store', $sale), [
            'refund_method' => 'cash',
            'items' => [
                ['sale_item_id' => $saleItem->id, 'quantity' => '3'],
            ],
        ])->assertSessionHasErrors('items');

        $this->assertSame(1, CreditNote::query()->count());
        $this->assertSame(8.0, (float) $this->stockQuantity($product->id));

        $this->post(route('tenant.sales.returns.store', $sale), [
            'refund_method' => 'cash',
            'items' => [
                ['sale_item_id' => $saleItem->id, 'quantity' => '2'],
            ],
        ])->assertRedirect();

        $second = CreditNote::query()->where('sale_id', $sale->id)->orderByDesc('id')->firstOrFail();
        $this->assertSame('NC-2', $second->folio());
        $this->assertEquals(232, (float) $second->refund_amount);
        $this->assertSame(10.0, (float) $this->stockQuantity($product->id));

        $this->post(route('tenant.sales.returns.store', $sale), [
            'refund_method' => 'cash',
            'items' => [
                ['sale_item_id' => $saleItem->id, 'quantity' => '1'],
            ],
        ])->assertSessionHasErrors('items');
    }

    public function test_refund_method_must_match_original_unless_user_has_override_permission(): void
    {
        $product = $this->createProduct(['price' => 100, 'cost' => 50, 'track_stock' => false]);
        $device = $this->createDevice();

        $this->claimRange($device['token'], 4);
        $firstSale = $this->pushSale($device['token'], [
            'saleUuid' => (string) Str::uuid(),
            'number' => 1,
            'productUuid' => $product->uuid,
            'quantity' => '1',
            'unitPrice' => '100.00',
            'taxRate' => '0',
            'payments' => [['method' => 'card', 'amount' => '100.00']],
        ]);

        $cashier = User::factory()->create();
        $this->tenant->memberships()->create(['user_id' => $cashier->id, 'role' => 'cashier']);
        $item = $firstSale->items()->firstOrFail();

        $this->actingAs($cashier);

        $this->post(route('tenant.sales.returns.store', $firstSale), [
            'refund_method' => 'cash',
            'items' => [['sale_item_id' => $item->id, 'quantity' => '1']],
        ])->assertSessionHasErrors('refund_method');

        $this->assertSame(0, CreditNote::query()->count());

        $this->post(route('tenant.sales.returns.store', $firstSale), [
            'refund_method' => 'card',
            'items' => [['sale_item_id' => $item->id, 'quantity' => '1']],
        ])->assertRedirect();

        $this->assertSame(1, CreditNote::query()->count());

        $secondSale = $this->pushSale($device['token'], [
            'saleUuid' => (string) Str::uuid(),
            'number' => 2,
            'productUuid' => $product->uuid,
            'quantity' => '1',
            'unitPrice' => '100.00',
            'taxRate' => '0',
            'payments' => [['method' => 'card', 'amount' => '100.00']],
        ]);

        $this->actingAs($this->owner);
        $this->post(route('tenant.sales.returns.store', $secondSale), [
            'refund_method' => 'cash',
            'items' => [['sale_item_id' => $secondSale->items()->firstOrFail()->id, 'quantity' => '1']],
        ])->assertRedirect();

        $override = CreditNote::query()->where('sale_id', $secondSale->id)->firstOrFail();
        $this->assertSame('cash', $override->refund_method);
        $this->assertSame('NC-2', $override->folio());

        $warehouseUser = User::factory()->create();
        $this->tenant->memberships()->create(['user_id' => $warehouseUser->id, 'role' => 'warehouse']);

        $this->actingAs($warehouseUser)->get(route('tenant.credit-notes.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('tenant.credit-notes.index'))->assertOk();
    }

    public function test_pos_return_push_is_idempotent_attributes_cashier_and_updates_cash_expected(): void
    {
        $product = $this->createProduct(['price' => 100, 'cost' => 50, 'track_stock' => true]);
        app(StockManager::class)->recordInitial($product, $this->warehouse(), 10, 50);

        $cashier = User::factory()->create(['name' => 'Cajera Ana']);
        $cashierMembership = $this->tenant->memberships()->create([
            'user_id' => $cashier->id,
            'role' => 'cashier',
        ]);
        $warehouseUser = User::factory()->create();
        $warehouseMembership = $this->tenant->memberships()->create([
            'user_id' => $warehouseUser->id,
            'role' => 'warehouse',
        ]);

        $device = $this->createDevice();
        $this->claimRange($device['token'], 2);

        $sessionUuid = (string) Str::uuid();
        $this->pushCashEvents($device['token'], [[
            'uuid' => $sessionUuid,
            'type' => 'opened',
            'opening_amount' => '500.00',
            'cashier_uuid' => $cashierMembership->uuid,
        ]])->assertOk()->assertJsonPath('results.0.status', 'accepted');

        $sale = $this->pushSale($device['token'], [
            'saleUuid' => (string) Str::uuid(),
            'number' => 1,
            'productUuid' => $product->uuid,
            'quantity' => '2',
            'unitPrice' => '100.00',
            'taxRate' => '0',
            'cashierUuid' => $cashierMembership->uuid,
            'cashSessionUuid' => $sessionUuid,
            'payments' => [['method' => 'cash', 'amount' => '200.00']],
        ]);

        $this->assertSame(8.0, (float) $this->stockQuantity($product->id));

        $returnUuid = (string) Str::uuid();
        $payload = [
            'uuid' => $returnUuid,
            'sale_uuid' => $sale->uuid,
            'cash_session_uuid' => $sessionUuid,
            'cashier_uuid' => $cashierMembership->uuid,
            'refund_method' => 'cash',
            'returned_at' => '2026-12-21T12:00:00-06:00',
            'notes' => 'Devolución POS',
            'items' => [[
                'product_uuid' => $product->uuid,
                'quantity' => '1',
            ]],
        ];

        $response = $this->pushReturns($device['token'], [$payload]);
        $response->assertOk()
            ->assertJsonPath('api_version', '1')
            ->assertJsonPath('results.0.uuid', $returnUuid)
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.credit_note.folio', 'NC-1')
            ->assertJsonPath('results.0.credit_note.refund_method', 'cash')
            ->assertJsonPath('results.0.credit_note.refund_amount', '100.00')
            ->assertJsonPath('results.0.credit_note.cashier_uuid', $cashierMembership->uuid)
            ->assertJsonPath('results.0.credit_note.cashier_name', 'Cajera Ana')
            ->assertJsonPath('results.0.errors', []);

        $creditNote = CreditNote::query()->where('uuid', $returnUuid)->firstOrFail();
        $this->assertSame('pos', $creditNote->source);
        $this->assertSame($cashierMembership->id, $creditNote->cashier_membership_id);
        $this->assertSame('Cajera Ana', $creditNote->cashier_name);
        $this->assertSame($cashier->id, $creditNote->created_by);
        $this->assertNotNull($creditNote->cash_session_id);
        $this->assertSame(9.0, (float) $this->stockQuantity($product->id));

        $movementCount = StockMovement::query()->where('type', StockMovement::TYPE_RETURN)->count();
        $this->assertSame(1, $movementCount);

        $duplicate = $this->pushReturns($device['token'], [$payload]);
        $duplicate->assertOk()
            ->assertJsonPath('results.0.status', 'duplicate')
            ->assertJsonPath('results.0.credit_note.folio', 'NC-1');

        $this->assertSame(1, CreditNote::query()->count());
        $this->assertSame(9.0, (float) $this->stockQuantity($product->id));
        $this->assertSame(1, StockMovement::query()->where('type', StockMovement::TYPE_RETURN)->count());

        $invalidCashier = $this->pushReturns($device['token'], [[
            ...$payload,
            'uuid' => (string) Str::uuid(),
            'cashier_uuid' => $warehouseMembership->uuid,
            'items' => [['product_uuid' => $product->uuid, 'quantity' => '1']],
        ]]);
        $invalidCashier->assertOk()->assertJsonPath('results.0.status', 'rejected');
        $this->assertStringContainsString('cajero', (string) $invalidCashier->json('results.0.errors.0'));

        $overReturn = $this->pushReturns($device['token'], [[
            ...$payload,
            'uuid' => (string) Str::uuid(),
            'items' => [['product_uuid' => $product->uuid, 'quantity' => '2']],
        ]]);
        $overReturn->assertOk()->assertJsonPath('results.0.status', 'rejected');
        $this->assertStringContainsString('supera', (string) $overReturn->json('results.0.errors.0'));

        $unknownProduct = $this->pushReturns($device['token'], [[
            ...$payload,
            'uuid' => (string) Str::uuid(),
            'items' => [['product_uuid' => (string) Str::uuid(), 'quantity' => '1']],
        ]]);
        $unknownProduct->assertOk()->assertJsonPath('results.0.status', 'rejected');

        $this->assertSame(1, CreditNote::query()->count());

        $this->pushCashEvents($device['token'], [[
            'uuid' => $sessionUuid,
            'type' => 'closed',
            'counted_amount' => '600.00',
            'cashier_uuid' => $cashierMembership->uuid,
        ]])->assertOk()
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.session.expected_amount', '600.00')
            ->assertJsonPath('results.0.session.difference', '0.00');

        $closedSessionReturn = $this->pushReturns($device['token'], [[
            ...$payload,
            'uuid' => (string) Str::uuid(),
            'items' => [['product_uuid' => $product->uuid, 'quantity' => '1']],
        ]]);
        $closedSessionReturn->assertOk()->assertJsonPath('results.0.status', 'rejected');
    }

    public function test_credit_notes_are_isolated_between_tenants(): void
    {
        $product = $this->createProduct(['price' => 100, 'cost' => 50, 'track_stock' => false]);
        $device = $this->createDevice();
        $this->claimRange($device['token'], 1);
        $sale = $this->pushSale($device['token'], [
            'saleUuid' => (string) Str::uuid(),
            'number' => 1,
            'productUuid' => $product->uuid,
            'quantity' => '1',
            'unitPrice' => '100.00',
            'taxRate' => '0',
            'payments' => [['method' => 'cash', 'amount' => '100.00']],
        ]);

        $saleItemId = $sale->items()->firstOrFail()->id;

        $this->post(route('tenant.sales.returns.store', $sale), [
            'refund_method' => 'cash',
            'items' => [['sale_item_id' => $saleItemId, 'quantity' => '1']],
        ])->assertRedirect();

        $creditNote = CreditNote::query()->firstOrFail();

        $otherTenant = Tenant::factory()->create();
        $otherOwner = User::factory()->create();
        $otherTenant->memberships()->create(['user_id' => $otherOwner->id, 'role' => 'owner']);

        $this->actingAs($otherOwner)
            ->withHeader('X-Tenant', $otherTenant->slug)
            ->get(route('tenant.credit-notes.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('creditNotes.data', 0));

        $this->actingAs($otherOwner)
            ->withHeader('X-Tenant', $otherTenant->slug)
            ->get(route('tenant.credit-notes.show', $creditNote))
            ->assertNotFound();

        $this->actingAs($otherOwner)
            ->withHeader('X-Tenant', $otherTenant->slug)
            ->post(route('tenant.sales.returns.store', $sale), [
                'refund_method' => 'cash',
                'items' => [['sale_item_id' => $saleItemId, 'quantity' => '1']],
            ])
            ->assertNotFound();

        $this->assertSame(1, CreditNote::query()->withoutGlobalScopes()->count());
    }

    private function createProduct(array $attributes = [])
    {
        return $this->tenant->products()->create(array_merge([
            'name' => 'Producto devolución',
            'sku' => 'DEV-'.Str::upper(Str::random(6)),
            'unit' => 'unit',
            'price' => 100,
            'cost' => 50,
            'track_stock' => true,
            'is_active' => true,
        ], $attributes));
    }

    private function warehouse()
    {
        return $this->tenant->warehouses()->findOrFail($this->warehouseId);
    }

    private function stockQuantity(int $productId): float
    {
        return (float) Stock::query()
            ->where('tenant_id', $this->tenant->id)
            ->where('warehouse_id', $this->warehouseId)
            ->where('product_id', $productId)
            ->value('quantity');
    }

    /**
     * @return array{device: PosDevice, token: string}
     */
    private function createDevice(string $name = 'Caja Devoluciones'): array
    {
        $manager = app(PosDeviceManager::class);
        $result = $manager->create(
            $this->tenant,
            $this->tenant->branches()->findOrFail($this->branchId),
            $this->warehouse(),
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
     * @param  array{saleUuid: string, number: int, productUuid: string, quantity: string, unitPrice: string, taxRate: string, payments: array<int, array{method: string, amount: string}>, cashierUuid?: string|null, cashSessionUuid?: string|null}  $data
     */
    private function pushSale(string $token, array $data): Sale
    {
        $total = array_sum(array_map(fn (array $payment): float => (float) $payment['amount'], $data['payments']));
        $subtotal = round($total / (1 + ((float) $data['taxRate'] / 100)), 2);
        $tax = round($total - $subtotal, 2);

        $payload = [
            'uuid' => $data['saleUuid'],
            'series' => 'POS',
            'number' => $data['number'],
            'sold_at' => '2026-12-21T10:00:00-06:00',
            'cashier_uuid' => $data['cashierUuid'] ?? null,
            'cash_session_uuid' => $data['cashSessionUuid'] ?? null,
            'items' => [[
                'product_uuid' => $data['productUuid'],
                'quantity' => $data['quantity'],
                'unit_price' => $data['unitPrice'],
                'tax_rate' => $data['taxRate'],
                'tax_included' => false,
            ]],
            'payments' => array_map(fn (array $payment): array => [
                'method' => $payment['method'],
                'amount' => $payment['amount'],
            ], $data['payments']),
            'totals' => [
                'subtotal' => number_format($subtotal, 2, '.', ''),
                'tax_total' => number_format($tax, 2, '.', ''),
                'total' => number_format($total, 2, '.', ''),
            ],
        ];

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('api.pos.sync.push'), ['sales' => [$payload]])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'accepted');

        return Sale::query()->where('uuid', $data['saleUuid'])->firstOrFail();
    }

    /**
     * @param  array<int, array<string, mixed>>  $returns
     */
    private function pushReturns(string $token, array $returns)
    {
        return $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('api.pos.sync.returns'), ['returns' => $returns]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $events
     */
    private function pushCashEvents(string $token, array $events)
    {
        return $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('api.pos.sync.cash-sessions'), ['events' => $events]);
    }
}
