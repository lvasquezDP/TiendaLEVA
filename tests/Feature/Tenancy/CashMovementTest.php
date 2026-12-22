<?php

namespace Tests\Feature\Tenancy;

use App\Enums\CashSessionStatus;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\PosDevice;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Pos\PosDeviceManager;
use App\Services\Tenancy\TenantProvisioner;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CashMovementTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private PosDevice $device;

    private string $token;

    private string $cashierUuid;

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

        $cashier = User::factory()->create(['name' => 'Cajera Ana']);
        $cashierMembership = $this->tenant->memberships()->create([
            'user_id' => $cashier->id,
            'role' => 'cashier',
        ]);
        $this->cashierUuid = (string) $cashierMembership->uuid;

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

    public function test_pos_cash_movements_update_expected_are_idempotent_and_show_in_backoffice(): void
    {
        $product = $this->createProduct();
        $this->claimRange(2);

        $sessionUuid = (string) Str::uuid();
        $this->pushCashSessions([[
            'uuid' => $sessionUuid,
            'type' => 'opened',
            'opened_at' => '2026-12-21T09:00:00-06:00',
            'opening_amount' => '500.00',
            'cashier_uuid' => $this->cashierUuid,
        ]])->assertOk()->assertJsonPath('results.0.status', 'accepted');

        $depositUuid = (string) Str::uuid();
        $deposit = $this->pushCashMovements([[
            'uuid' => $depositUuid,
            'cash_session_uuid' => $sessionUuid,
            'type' => 'deposit',
            'amount' => '100.00',
            'reason' => 'Cambio adicional',
            'cashier_uuid' => $this->cashierUuid,
            'occurred_at' => '2026-12-21T10:00:00-06:00',
        ]]);

        $deposit->assertOk()
            ->assertJsonPath('api_version', '1')
            ->assertJsonPath('results.0.uuid', $depositUuid)
            ->assertJsonPath('results.0.type', 'deposit')
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.movement.type', 'deposit')
            ->assertJsonPath('results.0.movement.type_label', 'Depósito')
            ->assertJsonPath('results.0.movement.amount', '100.00')
            ->assertJsonPath('results.0.movement.effect_amount', '100.00')
            ->assertJsonPath('results.0.movement.reason', 'Cambio adicional')
            ->assertJsonPath('results.0.movement.cashier_uuid', $this->cashierUuid)
            ->assertJsonPath('results.0.movement.cashier_name', 'Cajera Ana')
            ->assertJsonPath('results.0.session.expected_amount', '600.00')
            ->assertJsonPath('results.0.errors', []);

        $storedDeposit = CashMovement::query()->where('uuid', $depositUuid)->firstOrFail();
        $this->assertSame($this->tenant->id, $storedDeposit->tenant_id);
        $this->assertSame(CashMovement::TYPE_DEPOSIT, $storedDeposit->type);
        $this->assertEquals(100, (float) $storedDeposit->amount);
        $this->assertSame('Cambio adicional', $storedDeposit->reason);
        $this->assertSame('Cajera Ana', $storedDeposit->cashier_name);
        $this->assertSame('2026-12-21 16:00:00', $storedDeposit->occurred_at?->format('Y-m-d H:i:s'));
        $this->assertNotNull($storedDeposit->synced_at);

        $this->pushCashMovements([[
            'uuid' => (string) Str::uuid(),
            'cash_session_uuid' => $sessionUuid,
            'type' => 'withdrawal',
            'amount' => '40.00',
            'reason' => 'Retiro a bóveda',
            'cashier_uuid' => $this->cashierUuid,
        ]])->assertOk()
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.movement.effect_amount', '-40.00')
            ->assertJsonPath('results.0.session.expected_amount', '560.00');

        $this->pushCashMovements([[
            'uuid' => (string) Str::uuid(),
            'cash_session_uuid' => $sessionUuid,
            'type' => 'adjustment',
            'amount' => '-10.00',
            'reason' => 'Faltante de conteo',
            'cashier_uuid' => $this->cashierUuid,
        ]])->assertOk()
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.movement.effect_amount', '-10.00')
            ->assertJsonPath('results.0.session.expected_amount', '550.00');

        $this->pushCashMovements([[
            'uuid' => (string) Str::uuid(),
            'cash_session_uuid' => $sessionUuid,
            'type' => 'adjustment',
            'amount' => '5.00',
            'reason' => 'Sobrante de conteo',
            'cashier_uuid' => $this->cashierUuid,
        ]])->assertOk()
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.movement.effect_amount', '5.00')
            ->assertJsonPath('results.0.session.expected_amount', '555.00');

        $duplicate = $this->pushCashMovements([[
            'uuid' => $depositUuid,
            'cash_session_uuid' => $sessionUuid,
            'type' => 'deposit',
            'amount' => '999.00',
            'reason' => 'Duplicado',
            'cashier_uuid' => $this->cashierUuid,
        ]]);

        $duplicate->assertOk()
            ->assertJsonPath('results.0.status', 'duplicate')
            ->assertJsonPath('results.0.movement.amount', '100.00')
            ->assertJsonPath('results.0.session.expected_amount', '555.00');
        $this->assertSame(4, CashMovement::query()->count());

        $this->pushSale($this->salePayload($product->uuid, $sessionUuid, 1, [
            ['method' => 'cash', 'amount' => '100.00'],
        ]))->assertOk()->assertJsonPath('results.0.status', 'accepted');

        $this->pushCashSessions([[
            'uuid' => $sessionUuid,
            'type' => 'closed',
            'closed_at' => '2026-12-21T18:00:00-06:00',
            'counted_amount' => '655.00',
            'cashier_uuid' => $this->cashierUuid,
        ]])->assertOk()
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.session.expected_amount', '655.00')
            ->assertJsonPath('results.0.session.counted_amount', '655.00')
            ->assertJsonPath('results.0.session.difference', '0.00');

        $session = CashSession::query()->where('uuid', $sessionUuid)->firstOrFail();

        $this->get(route('tenant.cash-sessions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('sessions.data', 1)
                ->where('sessions.data.0.id', $session->id)
                ->where('sessions.data.0.sales_count', 1)
                ->where('sessions.data.0.movements_count', 4)
                ->where('sessions.data.0.expected_amount', '655.00'));

        $this->get(route('tenant.cash-sessions.show', $session))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/cash-sessions/show')
                ->where('session.expected_amount', '655.00')
                ->where('session.cash_sales_total', '100.00')
                ->where('session.movements_net', '55.00')
                ->where('session.movements_count', 4)
                ->where('session.difference', '0.00')
                ->has('session.movements', 4)
                ->where('session.movements.0.type', 'deposit')
                ->where('session.movements.0.type_label', 'Depósito')
                ->where('session.movements.0.amount', '100.00')
                ->where('session.movements.0.effect_amount', '100.00')
                ->where('session.movements.0.reason', 'Cambio adicional')
                ->where('session.movements.0.cashier', 'Cajera Ana')
                ->where('session.movements.1.type', 'withdrawal')
                ->where('session.movements.1.effect_amount', '-40.00'));
    }

    public function test_cash_movements_validate_payload_session_state_device_and_tenant(): void
    {
        $sessionUuid = (string) Str::uuid();
        $this->pushCashSessions([[
            'uuid' => $sessionUuid,
            'type' => 'opened',
            'opened_at' => '2026-12-21T09:00:00-06:00',
            'opening_amount' => '500.00',
        ]])->assertOk();

        $this->withHeader('Authorization', 'Bearer '.$this->token)
            ->postJson(route('api.pos.sync.cash-movements'), ['movements' => [[
                'uuid' => (string) Str::uuid(),
                'cash_session_uuid' => $sessionUuid,
                'type' => 'deposit',
                'amount' => '50.00',
                'cashier_uuid' => $this->cashierUuid,
            ]]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('movements.0.reason');

        $this->pushCashMovements([[
            'uuid' => (string) Str::uuid(),
            'cash_session_uuid' => $sessionUuid,
            'type' => 'transfer',
            'amount' => '50.00',
            'reason' => 'Tipo inválido',
            'cashier_uuid' => $this->cashierUuid,
        ]])->assertStatus(422)->assertJsonValidationErrors('movements.0.type');

        $zeroWithdrawal = $this->pushCashMovements([[
            'uuid' => (string) Str::uuid(),
            'cash_session_uuid' => $sessionUuid,
            'type' => 'withdrawal',
            'amount' => '0',
            'reason' => 'Cero',
            'cashier_uuid' => $this->cashierUuid,
        ]]);
        $zeroWithdrawal->assertOk()
            ->assertJsonPath('results.0.status', 'rejected')
            ->assertJsonPath('results.0.movement', null)
            ->assertJsonPath('results.0.session', null);
        $this->assertStringContainsString('mayor que cero', (string) $zeroWithdrawal->json('results.0.errors.0'));

        $negativeWithdrawal = $this->pushCashMovements([[
            'uuid' => (string) Str::uuid(),
            'cash_session_uuid' => $sessionUuid,
            'type' => 'withdrawal',
            'amount' => '-10',
            'reason' => 'Negativo',
            'cashier_uuid' => $this->cashierUuid,
        ]]);
        $negativeWithdrawal->assertOk()->assertJsonPath('results.0.status', 'rejected');

        $zeroAdjustment = $this->pushCashMovements([[
            'uuid' => (string) Str::uuid(),
            'cash_session_uuid' => $sessionUuid,
            'type' => 'adjustment',
            'amount' => '0',
            'reason' => 'Cero',
            'cashier_uuid' => $this->cashierUuid,
        ]]);
        $zeroAdjustment->assertOk()->assertJsonPath('results.0.status', 'rejected');
        $this->assertStringContainsString('no puede ser cero', (string) $zeroAdjustment->json('results.0.errors.0'));

        $unknownSession = $this->pushCashMovements([[
            'uuid' => (string) Str::uuid(),
            'cash_session_uuid' => (string) Str::uuid(),
            'type' => 'deposit',
            'amount' => '10',
            'reason' => 'Sesión inexistente',
            'cashier_uuid' => $this->cashierUuid,
        ]]);
        $unknownSession->assertOk()->assertJsonPath('results.0.status', 'rejected');
        $this->assertStringContainsString('sesión de caja', (string) $unknownSession->json('results.0.errors.0'));

        $invalidCashier = $this->pushCashMovements([[
            'uuid' => (string) Str::uuid(),
            'cash_session_uuid' => $sessionUuid,
            'type' => 'deposit',
            'amount' => '10',
            'reason' => 'Cajero inválido',
            'cashier_uuid' => (string) Str::uuid(),
        ]]);
        $invalidCashier->assertOk()->assertJsonPath('results.0.status', 'rejected');
        $this->assertStringContainsString('cajero', (string) $invalidCashier->json('results.0.errors.0'));

        $valid = $this->pushCashMovements([[
            'uuid' => (string) Str::uuid(),
            'cash_session_uuid' => $sessionUuid,
            'type' => 'deposit',
            'amount' => '50.00',
            'reason' => 'Cambio',
            'cashier_uuid' => $this->cashierUuid,
        ]]);
        $valid->assertOk()
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.session.expected_amount', '550.00');
        $validMovementUuid = (string) $valid->json('results.0.uuid');
        $this->assertSame(1, CashMovement::query()->count());

        $secondDevice = $this->createDevice('Caja 2', $this->tenant);
        $foreignMovement = $this->pushCashMovements([[
            'uuid' => (string) Str::uuid(),
            'cash_session_uuid' => $sessionUuid,
            'type' => 'withdrawal',
            'amount' => '10.00',
            'reason' => 'Otra terminal',
            'cashier_uuid' => $this->cashierUuid,
        ]], $secondDevice['token']);
        $foreignMovement->assertOk()->assertJsonPath('results.0.status', 'rejected');

        $reusedUuid = $this->pushCashMovements([[
            'uuid' => $validMovementUuid,
            'cash_session_uuid' => $sessionUuid,
            'type' => 'deposit',
            'amount' => '50.00',
            'reason' => 'UUID de otra terminal',
            'cashier_uuid' => $this->cashierUuid,
        ]], $secondDevice['token']);
        $reusedUuid->assertOk()->assertJsonPath('results.0.status', 'rejected');

        $otherTenant = Tenant::factory()->create();
        app(TenantContext::class)->set($otherTenant);
        app(TenantProvisioner::class)->provision($otherTenant);
        $otherDevice = $this->createDevice('Caja Ajena', $otherTenant);
        $crossTenant = $this->withHeader('X-Tenant', $otherTenant->slug)
            ->withHeader('Authorization', 'Bearer '.$otherDevice['token'])
            ->postJson(route('api.pos.sync.cash-movements'), ['movements' => [[
                'uuid' => (string) Str::uuid(),
                'cash_session_uuid' => $sessionUuid,
                'type' => 'deposit',
                'amount' => '10.00',
                'reason' => 'Sesión ajena',
                'cashier_uuid' => $this->cashierUuid,
            ]]]);
        $crossTenant->assertOk()->assertJsonPath('results.0.status', 'rejected');
        app(TenantContext::class)->set($this->tenant);
        $this->assertSame(1, CashMovement::query()->count());

        $this->withHeader('X-Tenant', $this->tenant->slug);
        $this->pushCashSessions([[
            'uuid' => $sessionUuid,
            'type' => 'closed',
            'closed_at' => '2026-12-21T18:00:00-06:00',
            'counted_amount' => '550.00',
        ]])->assertOk()->assertJsonPath('results.0.status', 'accepted');

        $afterClose = $this->pushCashMovements([[
            'uuid' => (string) Str::uuid(),
            'cash_session_uuid' => $sessionUuid,
            'type' => 'withdrawal',
            'amount' => '10.00',
            'reason' => 'Caja cerrada',
            'cashier_uuid' => $this->cashierUuid,
        ]]);
        $afterClose->assertOk()->assertJsonPath('results.0.status', 'rejected');
        $this->assertSame(1, CashMovement::query()->count());
    }

    public function test_open_session_report_includes_cash_movements_in_expected_amount(): void
    {
        $sessionUuid = (string) Str::uuid();
        $this->pushCashSessions([[
            'uuid' => $sessionUuid,
            'type' => 'opened',
            'opened_at' => '2026-02-10T09:00:00-06:00',
            'opening_amount' => '300.00',
        ]])->assertOk();

        $this->pushCashMovements([[
            'uuid' => (string) Str::uuid(),
            'cash_session_uuid' => $sessionUuid,
            'type' => 'deposit',
            'amount' => '50.00',
            'reason' => 'Cambio extra',
            'cashier_uuid' => $this->cashierUuid,
            'occurred_at' => '2026-02-10T10:00:00-06:00',
        ]])->assertOk()->assertJsonPath('results.0.session.expected_amount', '350.00');

        $this->pushCashMovements([[
            'uuid' => (string) Str::uuid(),
            'cash_session_uuid' => $sessionUuid,
            'type' => 'withdrawal',
            'amount' => '20.00',
            'reason' => 'Retiro parcial',
            'cashier_uuid' => $this->cashierUuid,
            'occurred_at' => '2026-02-10T11:00:00-06:00',
        ]])->assertOk()->assertJsonPath('results.0.session.expected_amount', '330.00');

        $session = CashSession::query()->where('uuid', $sessionUuid)->firstOrFail();
        $this->assertSame(CashSessionStatus::Open, $session->status);

        $this->get(route('tenant.cash-sessions.show', $session))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('session.expected_amount', '330.00')
                ->where('session.cash_sales_total', '0.00')
                ->where('session.movements_net', '30.00')
                ->where('session.movements_count', 2)
                ->has('session.movements', 2));

        $this->get(route('tenant.reports.index', ['from' => '2026-02-01', 'to' => '2026-02-28']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.cash_sessions.summary.sessions_count', 1)
                ->where('report.cash_sessions.summary.open_count', 1)
                ->where('report.cash_sessions.summary.expected_total', '330.00')
                ->where('report.cash_sessions.rows.0.expected_amount', '330.00'));
    }

    /**
     * @param  array<int, array<string, mixed>>  $movements
     */
    private function pushCashMovements(array $movements, ?string $token = null)
    {
        return $this->withHeader('Authorization', 'Bearer '.($token ?? $this->token))
            ->postJson(route('api.pos.sync.cash-movements'), ['movements' => $movements]);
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
     * @return array{device: PosDevice, token: string}
     */
    private function createDevice(string $name, Tenant $tenant): array
    {
        $manager = app(PosDeviceManager::class);
        $result = $manager->create(
            $tenant,
            $tenant->branches()->firstOrFail(),
            $tenant->warehouses()->firstOrFail(),
            $name,
        );

        return [
            'device' => $result['device'],
            'token' => $manager->pair($tenant, $result['code'])['token'],
        ];
    }

    private function createProduct()
    {
        return $this->tenant->products()->create([
            'name' => 'Producto caja',
            'sku' => 'CAJA-1',
            'unit' => 'unit',
            'price' => 100,
            'cost' => 50,
            'track_stock' => false,
            'is_active' => true,
        ]);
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
