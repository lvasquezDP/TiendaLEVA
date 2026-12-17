<?php

namespace Tests\Feature\Tenancy;

use App\Models\PosDevice;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Pos\PosDeviceManager;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PosDevicePairingTest extends TestCase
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

        $warehouse = $this->tenant->warehouses()->firstOrFail();
        $this->branchId = (int) $warehouse->branch_id;
        $this->warehouseId = (int) $warehouse->id;

        $this->actingAs($this->owner);
        $this->withHeader('X-Tenant', $this->tenant->slug);
    }

    public function test_owner_creates_a_pos_device_and_sees_one_time_pairing_code(): void
    {
        $response = $this->post(route('tenant.pos-devices.store'), [
            'name' => 'Caja 1',
            'branch_id' => $this->branchId,
            'warehouse_id' => $this->warehouseId,
        ]);

        $response->assertRedirect(route('tenant.pos-devices.index'))->assertSessionHas('success');
        $code = session('pairing_code');

        $this->assertIsString($code);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{8}$/', $code);

        $device = $this->tenant->posDevices()->where('name', 'Caja 1')->firstOrFail();

        $this->assertTrue(Str::isUuid($device->uuid));
        $this->assertSame($this->branchId, $device->branch_id);
        $this->assertSame($this->warehouseId, $device->warehouse_id);
        $this->assertSame(PosDeviceManager::hashSecret($code), $device->pairing_code_hash);
        $this->assertNotSame($code, $device->pairing_code_hash);
        $this->assertNull($device->api_token_hash);
        $this->assertNotNull($device->pairing_expires_at);

        $this->get(route('tenant.pos-devices.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/pos-devices/index')
                ->has('devices', 1)
                ->where('devices.0.name', 'Caja 1')
                ->where('devices.0.status', 'pending')
                ->where('pairingCode', $code)
                ->where('pairingDeviceId', $device->id));
    }

    public function test_pos_device_can_pair_and_authenticate_with_bearer_token(): void
    {
        $result = app(PosDeviceManager::class)->create(
            $this->tenant,
            $this->tenant->branches()->findOrFail($this->branchId),
            $this->tenant->warehouses()->findOrFail($this->warehouseId),
            'Caja 1',
        );

        $response = $this->postJson(route('api.pos.pair'), [
            'code' => $result['code'],
        ]);

        $response->assertCreated()
            ->assertJsonPath('api_version', '1')
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('device.uuid', $result['device']->uuid)
            ->assertJsonPath('device.name', 'Caja 1')
            ->assertJsonPath('device.branch.uuid', $this->tenant->branches()->findOrFail($this->branchId)->uuid)
            ->assertJsonPath('device.warehouse.uuid', $this->tenant->warehouses()->findOrFail($this->warehouseId)->uuid)
            ->assertJsonPath('device.tenant.slug', $this->tenant->slug)
            ->assertJsonStructure(['token', 'server_time']);

        $token = $response->json('token');
        $device = $result['device']->fresh();

        $this->assertIsString($token);
        $this->assertSame(PosDeviceManager::hashSecret($token), $device->api_token_hash);
        $this->assertNotSame($token, $device->api_token_hash);
        $this->assertNotNull($device->paired_at);
        $this->assertNull($device->pairing_code_hash);
        $this->assertNull($device->pairing_expires_at);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson(route('api.pos.me'))
            ->assertOk()
            ->assertJsonPath('device.name', 'Caja 1')
            ->assertJsonPath('device.branch.uuid', $this->tenant->branches()->findOrFail($this->branchId)->uuid);

        $this->assertNotNull($device->fresh()->last_seen_at);

        $this->postJson(route('api.pos.pair'), ['code' => $result['code']])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');

        $this->withHeader('Authorization', 'Bearer token-invalido')
            ->getJson(route('api.pos.me'))
            ->assertUnauthorized();

        $this->withHeader('Authorization', '')
            ->getJson(route('api.pos.me'))
            ->assertUnauthorized();
    }

    public function test_revoking_device_and_regenerating_code_invalidates_old_token(): void
    {
        $manager = app(PosDeviceManager::class);
        $result = $manager->create(
            $this->tenant,
            $this->tenant->branches()->findOrFail($this->branchId),
            $this->tenant->warehouses()->findOrFail($this->warehouseId),
            'Caja 1',
        );
        $paired = $manager->pair($this->tenant, $result['code']);
        $oldToken = $paired['token'];
        $device = $result['device'];

        $this->post(route('tenant.pos-devices.revoke', $device))
            ->assertRedirect(route('tenant.pos-devices.index'))
            ->assertSessionHas('success');

        $this->assertNotNull($device->fresh()->revoked_at);
        $this->assertNull($device->fresh()->api_token_hash);

        $this->withHeader('Authorization', 'Bearer '.$oldToken)
            ->getJson(route('api.pos.me'))
            ->assertUnauthorized();

        $this->post(route('tenant.pos-devices.pairing-code', $device))
            ->assertRedirect(route('tenant.pos-devices.index'))
            ->assertSessionHas('pairing_code');

        $newCode = session('pairing_code');
        $this->assertNotSame($result['code'], $newCode);
        $this->assertNull($device->fresh()->revoked_at);
        $this->assertNull($device->fresh()->api_token_hash);

        $newPair = $this->postJson(route('api.pos.pair'), ['code' => $newCode])
            ->assertCreated();
        $newToken = $newPair->json('token');

        $this->withHeader('Authorization', 'Bearer '.$oldToken)
            ->getJson(route('api.pos.me'))
            ->assertUnauthorized();

        $this->withHeader('Authorization', 'Bearer '.$newToken)
            ->getJson(route('api.pos.me'))
            ->assertOk();
    }

    public function test_pairing_code_expires_and_invalid_code_is_rejected(): void
    {
        $result = app(PosDeviceManager::class)->create(
            $this->tenant,
            $this->tenant->branches()->findOrFail($this->branchId),
            $this->tenant->warehouses()->findOrFail($this->warehouseId),
            'Caja 1',
        );

        $this->postJson(route('api.pos.pair'), ['code' => 'NOEXISTE'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');

        $this->travel(20)->minutes();

        $this->postJson(route('api.pos.pair'), ['code' => $result['code']])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');
    }

    public function test_pos_devices_and_tokens_are_isolated_between_tenants(): void
    {
        $other = Tenant::factory()->create();
        app(TenantProvisioner::class)->provision($other);
        $otherWarehouse = $other->warehouses()->firstOrFail();
        $otherBranch = $other->branches()->firstOrFail();
        $otherDeviceId = DB::table('pos_devices')->insertGetId([
            'tenant_id' => $other->id,
            'uuid' => (string) Str::uuid(),
            'branch_id' => $otherBranch->id,
            'warehouse_id' => $otherWarehouse->id,
            'name' => 'Caja ajena',
            'pairing_code_hash' => PosDeviceManager::hashSecret('AJENO123'),
            'pairing_expires_at' => now()->addMinutes(15),
            'api_token_hash' => PosDeviceManager::hashSecret('token-ajeno'),
            'paired_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $otherDevice = PosDevice::query()->withoutGlobalScope('tenant')->findOrFail($otherDeviceId);

        $this->postJson(route('api.pos.pair'), ['code' => 'AJENO123'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('code');

        $this->withHeader('Authorization', 'Bearer token-ajeno')
            ->getJson(route('api.pos.me'))
            ->assertUnauthorized();

        $this->post(route('tenant.pos-devices.revoke', $otherDevice))->assertNotFound();
        $this->post(route('tenant.pos-devices.pairing-code', $otherDevice))->assertNotFound();

        $this->post(route('tenant.pos-devices.store'), [
            'name' => 'Caja con referencias ajenas',
            'branch_id' => $otherBranch->id,
            'warehouse_id' => $otherWarehouse->id,
        ])->assertSessionHasErrors(['branch_id', 'warehouse_id']);

        $this->assertSame(0, $this->tenant->posDevices()->count());
        $this->assertDatabaseHas('pos_devices', ['id' => $otherDeviceId, 'name' => 'Caja ajena']);
    }
}
