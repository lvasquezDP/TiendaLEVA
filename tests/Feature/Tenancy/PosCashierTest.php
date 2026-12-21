<?php

namespace Tests\Feature\Tenancy;

use App\Models\CashSession;
use App\Models\Membership;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Pos\PosDeviceManager;
use App\Services\Tenancy\TeamManager;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PosCashierTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private Membership $ownerMembership;

    private User $cashier;

    private Membership $cashierMembership;

    private User $warehouseUser;

    private Membership $warehouseMembership;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->owner = User::factory()->create(['name' => 'Dueño Uno', 'email' => 'owner@example.test']);
        $this->ownerMembership = $this->tenant->memberships()->create([
            'user_id' => $this->owner->id,
            'role' => 'owner',
        ]);

        $this->cashier = User::factory()->create(['name' => 'Cajera Ana', 'email' => 'ana@example.test']);
        $this->cashierMembership = $this->tenant->memberships()->create([
            'user_id' => $this->cashier->id,
            'role' => 'cashier',
        ]);

        $this->warehouseUser = User::factory()->create(['name' => 'Almacén Luis', 'email' => 'luis@example.test']);
        $this->warehouseMembership = $this->tenant->memberships()->create([
            'user_id' => $this->warehouseUser->id,
            'role' => 'warehouse',
        ]);

        app(TenantProvisioner::class)->provision($this->tenant);

        $this->actingAs($this->owner);
        $this->withHeader('X-Tenant', $this->tenant->slug);
    }

    public function test_owner_configures_pos_pin_for_cashiers_only_with_hashed_storage(): void
    {
        $this->put(route('tenant.team.pos-pin.update', $this->cashierMembership->id), ['pin' => '4821'])
            ->assertRedirect(route('tenant.team.index'))
            ->assertSessionHas('success');

        $membership = $this->cashierMembership->fresh();
        $this->assertTrue($membership->hasPosPin());
        $this->assertNotSame('4821', $membership->pos_pin_hash);
        $this->assertSame(hash('sha256', $membership->pos_pin_salt.':4821'), $membership->pos_pin_hash);
        $this->assertNotNull($membership->pos_pin_set_at);

        $this->get(route('tenant.team.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/team/index')
                ->where('members.1.has_pos_pin', true)
                ->where('members.1.can_operate_pos', true)
                ->where('members.2.can_operate_pos', false)
                ->where('roles.2.can_operate_pos', true)
                ->where('roles.3.can_operate_pos', false));

        $this->put(route('tenant.team.pos-pin.update', $this->cashierMembership->id), ['pin' => '12'])
            ->assertSessionHasErrors('pin');
        $this->put(route('tenant.team.pos-pin.update', $this->cashierMembership->id), ['pin' => 'abcd'])
            ->assertSessionHasErrors('pin');
        $this->put(route('tenant.team.pos-pin.update', $this->warehouseMembership->id), ['pin' => '1234'])
            ->assertSessionHasErrors('pin');

        $this->assertSame($membership->pos_pin_hash, $this->cashierMembership->fresh()->pos_pin_hash);
        $this->assertNull($this->warehouseMembership->fresh()->pos_pin_hash);

        $admin = User::factory()->create();
        $adminMembership = $this->tenant->memberships()->create(['user_id' => $admin->id, 'role' => 'admin']);

        $this->actingAs($admin);
        $this->put(route('tenant.team.pos-pin.update', $this->ownerMembership->id), ['pin' => '9999'])
            ->assertSessionHasErrors('pin');
        $this->assertNull($this->ownerMembership->fresh()->pos_pin_hash);

        $this->actingAs($this->owner);
        app(TeamManager::class)->setPosPin($this->tenant, $this->owner, $adminMembership, '7777');
        $this->assertTrue($adminMembership->fresh()->hasPosPin());
    }

    public function test_pull_syncs_cashiers_with_pin_hashes_and_deletion_tombstones(): void
    {
        app(TeamManager::class)->setPosPin($this->tenant, $this->owner, $this->cashierMembership, '4821');

        $token = $this->pairDevice();

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson(route('api.pos.sync.pull', ['resources' => 'cashiers']))
            ->assertOk()
            ->assertJsonCount(3, 'changes.cashiers');

        $cashiers = collect($response->json('changes.cashiers'))->keyBy('uuid');
        $payload = $cashiers[$this->cashierMembership->uuid];

        $this->assertSame('Cajera Ana', $payload['name']);
        $this->assertSame('cashier', $payload['role']);
        $this->assertTrue($payload['can_operate_pos']);
        $this->assertSame($this->cashierMembership->fresh()->pos_pin_salt, $payload['pin_salt']);
        $this->assertSame(hash('sha256', $payload['pin_salt'].':4821'), $payload['pin_hash']);
        $this->assertStringNotContainsString('4821', (string) $response->getContent());

        $warehousePayload = $cashiers[$this->warehouseMembership->uuid];
        $this->assertFalse($warehousePayload['can_operate_pos']);
        $this->assertNull($warehousePayload['pin_hash']);
        $this->assertNull($warehousePayload['pin_salt']);

        $cursor = $response->json('cursor');
        $cashierUuid = $this->cashierMembership->uuid;
        $this->travel(2)->seconds();
        $this->cashierMembership->delete();

        $incremental = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson(route('api.pos.sync.pull', ['resources' => 'cashiers', 'cursor' => $cursor]))
            ->assertOk();

        $this->assertSame([], $incremental->json('changes.cashiers'));
        $this->assertCount(1, $incremental->json('deleted'));
        $this->assertSame('cashiers', $incremental->json('deleted.0.resource'));
        $this->assertSame($cashierUuid, $incremental->json('deleted.0.uuid'));
    }

    public function test_sale_push_attributes_cashier_and_rejects_invalid_cashiers(): void
    {
        $product = $this->tenant->products()->create([
            'name' => 'Producto sin stock',
            'sku' => 'SIN-001',
            'unit' => 'unit',
            'price' => 100,
            'cost' => 50,
            'track_stock' => false,
            'is_active' => true,
        ]);
        $token = $this->pairDevice();
        $this->claimRange($token, 3);

        $accepted = $this->pushSale($token, $this->salePayload($product->uuid, 1, $this->cashierMembership->uuid));
        $accepted->assertOk()
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.cashier_uuid', $this->cashierMembership->uuid)
            ->assertJsonPath('results.0.cashier_name', 'Cajera Ana');

        $stored = Sale::query()->where('uuid', $accepted->json('results.0.uuid'))->firstOrFail();
        $this->assertSame($this->cashierMembership->id, $stored->cashier_membership_id);
        $this->assertSame($this->cashierMembership->uuid, $stored->cashier_uuid);
        $this->assertSame('Cajera Ana', $stored->cashier_name);

        $rejected = $this->pushSale($token, $this->salePayload($product->uuid, 2, $this->warehouseMembership->uuid));
        $rejected->assertOk()->assertJsonPath('results.0.status', 'rejected');
        $this->assertStringContainsString('cajero', (string) $rejected->json('results.0.errors.0'));

        $unknown = $this->pushSale($token, $this->salePayload($product->uuid, 3, (string) Str::uuid()));
        $unknown->assertOk()->assertJsonPath('results.0.status', 'rejected');

        $this->assertSame(1, Sale::query()->count());

        $this->get(route('tenant.sales.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('sales.data', 1)
                ->where('sales.data.0.cashier', 'Cajera Ana'));

        $this->get(route('tenant.sales.show', $stored))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('sale.cashier', 'Cajera Ana')
                ->where('sale.cashier_uuid', $this->cashierMembership->uuid));
    }

    public function test_cash_session_records_opening_and_closing_cashiers(): void
    {
        $product = $this->tenant->products()->create([
            'name' => 'Producto caja',
            'sku' => 'CAJA-2',
            'unit' => 'unit',
            'price' => 100,
            'cost' => 50,
            'track_stock' => false,
            'is_active' => true,
        ]);
        $token = $this->pairDevice();
        $this->claimRange($token, 2);

        $sessionUuid = (string) Str::uuid();

        $opened = $this->pushCashEvents($token, [[
            'uuid' => $sessionUuid,
            'type' => 'opened',
            'opening_amount' => '500.00',
            'opened_at' => '2026-12-21T09:00:00-06:00',
            'cashier_uuid' => $this->cashierMembership->uuid,
        ]]);

        $opened->assertOk()
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.session.opened_by.uuid', $this->cashierMembership->uuid)
            ->assertJsonPath('results.0.session.opened_by.name', 'Cajera Ana')
            ->assertJsonPath('results.0.session.closed_by', null);

        $this->pushSale($token, $this->salePayload($product->uuid, 1, $this->cashierMembership->uuid, $sessionUuid))
            ->assertOk()
            ->assertJsonPath('results.0.status', 'accepted');

        $secondCashier = User::factory()->create(['name' => 'Cajero Beto']);
        $secondMembership = $this->tenant->memberships()->create(['user_id' => $secondCashier->id, 'role' => 'cashier']);

        $invalidClose = $this->pushCashEvents($token, [[
            'uuid' => $sessionUuid,
            'type' => 'closed',
            'counted_amount' => '600.00',
            'cashier_uuid' => $this->warehouseMembership->uuid,
        ]]);
        $invalidClose->assertOk()->assertJsonPath('results.0.status', 'rejected');

        $closed = $this->pushCashEvents($token, [[
            'uuid' => $sessionUuid,
            'type' => 'closed',
            'closed_at' => '2026-12-21T18:00:00-06:00',
            'counted_amount' => '600.00',
            'cashier_uuid' => $secondMembership->uuid,
        ]]);

        $closed->assertOk()
            ->assertJsonPath('results.0.status', 'accepted')
            ->assertJsonPath('results.0.session.opened_by.uuid', $this->cashierMembership->uuid)
            ->assertJsonPath('results.0.session.closed_by.uuid', $secondMembership->uuid)
            ->assertJsonPath('results.0.session.closed_by.name', 'Cajero Beto')
            ->assertJsonPath('results.0.session.expected_amount', '600.00')
            ->assertJsonPath('results.0.session.difference', '0.00');

        $session = CashSession::query()->where('uuid', $sessionUuid)->firstOrFail();
        $this->assertSame($this->cashierMembership->id, $session->opened_by_membership_id);
        $this->assertSame('Cajera Ana', $session->opened_by_name);
        $this->assertSame($secondMembership->id, $session->closed_by_membership_id);
        $this->assertSame('Cajero Beto', $session->closed_by_name);

        $this->actingAs($this->owner);
        $this->get(route('tenant.cash-sessions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('sessions.data', 1)
                ->where('sessions.data.0.opened_by', 'Cajera Ana')
                ->where('sessions.data.0.closed_by', 'Cajero Beto'));

        $this->get(route('tenant.cash-sessions.show', $session))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('session.opened_by', 'Cajera Ana')
                ->where('session.closed_by', 'Cajero Beto'));

        $newSessionUuid = (string) Str::uuid();
        $this->pushCashEvents($token, [[
            'uuid' => $newSessionUuid,
            'type' => 'opened',
            'opening_amount' => '100.00',
            'cashier_uuid' => $this->warehouseMembership->uuid,
        ]])->assertOk()->assertJsonPath('results.0.status', 'rejected');

        $this->pushCashEvents($token, [[
            'uuid' => $newSessionUuid,
            'type' => 'opened',
            'opening_amount' => '100.00',
            'cashier_uuid' => $this->cashierMembership->uuid,
        ]])->assertOk()->assertJsonPath('results.0.status', 'accepted');
    }

    private function pairDevice(): string
    {
        $manager = app(PosDeviceManager::class);
        $result = $manager->create(
            $this->tenant,
            $this->tenant->branches()->firstOrFail(),
            $this->tenant->warehouses()->firstOrFail(),
            'Caja Cajeros',
        );

        return $manager->pair($this->tenant, $result['code'])['token'];
    }

    private function claimRange(string $token, int $size): void
    {
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('api.pos.sync.numbering.claim'), ['series' => 'POS', 'size' => $size])
            ->assertCreated();
    }

    /**
     * @return array<string, mixed>
     */
    private function salePayload(string $productUuid, int $number, string $cashierUuid, ?string $cashSessionUuid = null): array
    {
        $saleUuid = (string) Str::uuid();

        return [
            'uuid' => $saleUuid,
            'series' => 'POS',
            'number' => $number,
            'sold_at' => '2026-12-21T10:00:00-06:00',
            'cashier_uuid' => $cashierUuid,
            'cash_session_uuid' => $cashSessionUuid,
            'items' => [[
                'product_uuid' => $productUuid,
                'quantity' => '1',
                'unit_price' => '100.00',
                'tax_rate' => '0',
                'tax_included' => false,
            ]],
            'payments' => [[
                'method' => 'cash',
                'amount' => '100.00',
            ]],
            'totals' => [
                'subtotal' => '100.00',
                'tax_total' => '0.00',
                'total' => '100.00',
            ],
        ];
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
     * @param  array<int, array<string, mixed>>  $events
     */
    private function pushCashEvents(string $token, array $events)
    {
        return $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson(route('api.pos.sync.cash-sessions'), ['events' => $events]);
    }
}
