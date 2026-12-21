<?php

namespace Tests\Feature\Tenancy;

use App\Enums\CashSessionStatus;
use App\Models\CashSession;
use App\Models\PosDevice;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Pos\PosDeviceManager;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PosCashSessionTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private PosDevice $device;

    private string $token;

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

        $manager = app(PosDeviceManager::class);
        $result = $manager->create(
            $this->tenant,
            $this->tenant->branches()->firstOrFail(),
            $this->tenant->warehouses()->firstOrFail(),
            'Caja 1',
        );
        $this->device = $result['device'];
        $this->token = $manager->pair($this->tenant, $result['code'])['token'];

        $this->actingAs($this->owner);
        $this->withHeader('X-Tenant', $this->tenant->slug);
    }

    public function test_cash_session_can_be_opened_and_duplicate_or_second_open_is_rejected(): void
    {
        $uuid = (string) Str::uuid();
        $event = [
            'uuid' => $uuid,
            'type' => 'opened',
            'opened_at' => '2026-12-21T09:00:00-06:00',
            'opening_amount' => '500.00',
        ];

        $response = $this->pushCashSessions([$event]);

        $response->assertOk()
            ->assertJsonPath('api_version', '1')
            ->assertJsonPath('results.0.uuid', $uuid)
            ->assertJsonPath('results.0.type', 'opened')
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.session.status', 'open')
            ->assertJsonPath('results.0.session.opening_amount', '500.00')
            ->assertJsonPath('results.0.session.expected_amount', '500.00')
            ->assertJsonPath('results.0.session.counted_amount', null)
            ->assertJsonPath('results.0.session.difference', null)
            ->assertJsonPath('results.0.session.device_uuid', $this->device->uuid)
            ->assertJsonPath('results.0.session.branch_uuid', $this->tenant->branches()->firstOrFail()->uuid)
            ->assertJsonPath('results.0.session.warehouse_uuid', $this->tenant->warehouses()->firstOrFail()->uuid)
            ->assertJsonPath('results.0.errors', []);

        $session = CashSession::query()->where('uuid', $uuid)->firstOrFail();
        $this->assertSame($this->device->id, $session->pos_device_id);
        $this->assertSame($this->tenant->warehouses()->firstOrFail()->id, $session->warehouse_id);
        $this->assertSame(CashSessionStatus::Open, $session->status);
        $this->assertSame('2026-12-21 15:00:00', $session->opened_at?->format('Y-m-d H:i:s'));

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->getJson(route('api.pos.me'))
            ->assertOk()
            ->assertJsonPath('cash_session.uuid', $uuid)
            ->assertJsonPath('cash_session.status', 'open')
            ->assertJsonPath('cash_session.opening_amount', '500.00')
            ->assertJsonPath('cash_session.expected_amount', '500.00');

        $this->pushCashSessions([$event])
            ->assertOk()
            ->assertJsonPath('results.0.status', 'duplicate')
            ->assertJsonPath('results.0.session.uuid', $uuid);

        $second = $this->pushCashSessions([[
            'uuid' => (string) Str::uuid(),
            'type' => 'opened',
            'opening_amount' => '200.00',
        ]]);

        $second->assertOk()
            ->assertJsonPath('results.0.status', 'rejected')
            ->assertJsonPath('results.0.session', null);
        $this->assertStringContainsString('Ya hay una sesión de caja abierta', $second->json('results.0.errors.0'));
        $this->assertSame(1, CashSession::query()->count());

        $this->postJson(route('api.pos.sync.cash-sessions'), ['events' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors('events');

        $this->pushCashSessions([[
            'uuid' => (string) Str::uuid(),
            'type' => 'closed',
            'counted_amount' => '100.00',
        ]])->assertOk()->assertJsonPath('results.0.status', 'rejected');
    }

    public function test_sales_link_to_open_session_and_close_calculates_expected_and_difference(): void
    {
        $product = $this->tenant->products()->create([
            'name' => 'Producto caja',
            'sku' => 'CAJA-1',
            'unit' => 'unit',
            'price' => 100,
            'cost' => 50,
            'track_stock' => false,
            'is_active' => true,
        ]);
        $this->claimRange(3);

        $sessionUuid = (string) Str::uuid();
        $this->pushCashSessions([[
            'uuid' => $sessionUuid,
            'type' => 'opened',
            'opened_at' => '2026-12-21T09:00:00-06:00',
            'opening_amount' => '500.00',
        ]])->assertOk()->assertJsonPath('results.0.status', 'accepted');

        $session = CashSession::query()->where('uuid', $sessionUuid)->firstOrFail();

        $this->pushSale($this->salePayload($product->uuid, $sessionUuid, 1, [
            ['method' => 'cash', 'amount' => '100.00'],
        ]))->assertOk()->assertJsonPath('results.0.status', 'accepted');

        $this->pushSale($this->salePayload($product->uuid, $sessionUuid, 2, [
            ['method' => 'card', 'amount' => '100.00'],
        ]))->assertOk()->assertJsonPath('results.0.status', 'accepted');

        $sales = Sale::query()->where('cash_session_id', $session->id)->orderBy('number')->get();
        $this->assertCount(2, $sales);
        $this->assertSame($session->id, $sales[0]->cash_session_id);
        $this->assertSame($session->id, $sales[1]->cash_session_id);

        $closeUuid = $sessionUuid;
        $close = $this->pushCashSessions([[
            'uuid' => $closeUuid,
            'type' => 'closed',
            'closed_at' => '2026-12-21T18:00:00-06:00',
            'counted_amount' => '620.00',
            'notes' => 'Faltó cambio',
        ]]);

        $close->assertOk()
            ->assertJsonPath('results.0.type', 'closed')
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.session.status', 'closed')
            ->assertJsonPath('results.0.session.opening_amount', '500.00')
            ->assertJsonPath('results.0.session.expected_amount', '600.00')
            ->assertJsonPath('results.0.session.counted_amount', '620.00')
            ->assertJsonPath('results.0.session.difference', '20.00')
            ->assertJsonPath('results.0.session.notes', 'Faltó cambio')
            ->assertJsonPath('results.0.errors', []);

        $session->refresh();
        $this->assertSame(CashSessionStatus::Closed, $session->status);
        $this->assertEquals(600, (float) $session->expected_amount);
        $this->assertEquals(620, (float) $session->counted_amount);
        $this->assertEquals(20, (float) $session->difference);
        $this->assertNotNull($session->closed_at);

        $this->pushCashSessions([[
            'uuid' => $sessionUuid,
            'type' => 'closed',
            'counted_amount' => '999.00',
        ]])->assertOk()
            ->assertJsonPath('results.0.status', 'duplicate')
            ->assertJsonPath('results.0.session.expected_amount', '600.00')
            ->assertJsonPath('results.0.session.counted_amount', '620.00');

        $closedSale = $this->pushSale($this->salePayload($product->uuid, $sessionUuid, 3, [
            ['method' => 'cash', 'amount' => '100.00'],
        ]));
        $closedSale->assertOk()->assertJsonPath('results.0.status', 'rejected');
        $this->assertStringContainsString('sesión de caja', $closedSale->json('results.0.errors.0'));
        $this->assertSame(2, Sale::query()->count());
    }

    public function test_cash_session_backoffice_lists_shows_filters_and_isolates_tenants(): void
    {
        $other = Tenant::factory()->create();
        app(TenantProvisioner::class)->provision($other);
        $otherManager = app(PosDeviceManager::class);
        $otherDeviceResult = $otherManager->create(
            $other,
            $other->branches()->firstOrFail(),
            $other->warehouses()->firstOrFail(),
            'Caja ajena',
        );
        $otherDevice = $otherDeviceResult['device'];
        $otherSessionId = DB::table('cash_sessions')->insertGetId([
            'tenant_id' => $other->id,
            'uuid' => (string) Str::uuid(),
            'branch_id' => $otherDevice->branch_id,
            'warehouse_id' => $otherDevice->warehouse_id,
            'pos_device_id' => $otherDevice->id,
            'status' => CashSessionStatus::Open->value,
            'opening_amount' => 100,
            'opened_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $product = $this->tenant->products()->create([
            'name' => 'Producto caja',
            'sku' => 'CAJA-1',
            'unit' => 'unit',
            'price' => 100,
            'cost' => 50,
            'track_stock' => false,
            'is_active' => true,
        ]);
        $this->claimRange(2);
        $sessionUuid = (string) Str::uuid();
        $this->pushCashSessions([[
            'uuid' => $sessionUuid,
            'type' => 'opened',
            'opened_at' => '2026-02-10T09:00:00-06:00',
            'opening_amount' => '300.00',
        ]])->assertOk();
        $session = CashSession::query()->where('uuid', $sessionUuid)->firstOrFail();
        $this->pushSale($this->salePayload($product->uuid, $sessionUuid, 1, [
            ['method' => 'cash', 'amount' => '100.00'],
        ]))->assertOk();
        $this->pushCashSessions([[
            'uuid' => $sessionUuid,
            'type' => 'closed',
            'closed_at' => '2026-02-10T18:00:00-06:00',
            'counted_amount' => '400.00',
        ]])->assertOk();

        $this->get(route('tenant.cash-sessions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/cash-sessions/index')
                ->has('sessions.data', 1)
                ->where('sessions.data.0.id', $session->id)
                ->where('sessions.data.0.status', 'closed')
                ->where('sessions.data.0.expected_amount', '400.00')
                ->where('sessions.data.0.counted_amount', '400.00')
                ->where('sessions.data.0.sales_count', 1));

        $this->get(route('tenant.cash-sessions.index', [
            'status' => 'closed',
            'device_id' => $this->device->id,
            'from' => '2026-02-01',
            'to' => '2026-02-28',
        ]))->assertOk()->assertInertia(fn (Assert $page) => $page->has('sessions.data', 1));

        $this->get(route('tenant.cash-sessions.index', ['status' => 'open']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('sessions.data', 0));

        $this->get(route('tenant.cash-sessions.index', ['from' => 'no-es-fecha']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('sessions.data', 1)
                ->where('filters.from', null));

        $this->get(route('tenant.cash-sessions.show', $session))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/cash-sessions/show')
                ->where('session.id', $session->id)
                ->where('session.expected_amount', '400.00')
                ->where('session.cash_sales_total', '100.00')
                ->where('session.difference', '0.00')
                ->has('session.sales', 1)
                ->where('session.sales.0.cash_paid', '100.00'));

        $this->get(route('tenant.cash-sessions.show', $otherSessionId))->assertNotFound();
    }

    /**
     * @param  array<int, array<string, mixed>>  $events
     */
    private function pushCashSessions(array $events)
    {
        return $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson(route('api.pos.sync.cash-sessions'), ['events' => $events]);
    }

    private function claimRange(int $size): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson(route('api.pos.sync.numbering.claim'), ['series' => 'POS', 'size' => $size])
            ->assertCreated();
    }

    /**
     * @param  array<int, array<string, mixed>>  $payments
     * @return array<string, mixed>
     */
    private function salePayload(string $productUuid, string $cashSessionUuid, int $number, array $payments): array
    {
        $total = array_sum(array_map(fn (array $payment): float => (float) $payment['amount'], $payments));

        return [
            'uuid' => (string) Str::uuid(),
            'series' => 'POS',
            'number' => $number,
            'sold_at' => '2026-12-21T10:00:00-06:00',
            'cash_session_uuid' => $cashSessionUuid,
            'items' => [[
                'product_uuid' => $productUuid,
                'quantity' => '1',
                'unit_price' => number_format($total, 2, '.', ''),
                'tax_rate' => '0',
                'tax_included' => false,
            ]],
            'payments' => array_map(fn (array $payment): array => [
                'method' => $payment['method'],
                'amount' => $payment['amount'],
            ], $payments),
            'totals' => [
                'subtotal' => number_format($total, 2, '.', ''),
                'tax_total' => '0.00',
                'total' => number_format($total, 2, '.', ''),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $sale
     */
    private function pushSale(array $sale)
    {
        return $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson(route('api.pos.sync.push'), ['sales' => [$sale]]);
    }
}
