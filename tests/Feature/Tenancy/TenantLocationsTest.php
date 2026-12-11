<?php

namespace Tests\Feature\Tenancy;

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TenantLocationsTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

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

        $this->actingAs($this->owner);
        $this->withHeader('X-Tenant', $this->tenant->slug);
    }

    public function test_locations_page_renders_the_default_branch_and_warehouse(): void
    {
        $this->get(route('tenant.locations.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/locations/index')
                ->has('branches', 1)
                ->has('warehouses', 1)
                ->where('branches.0.name', 'Sucursal principal')
                ->where('warehouses.0.name', 'Almacén principal'));
    }

    public function test_it_creates_and_updates_branches_and_warehouses(): void
    {
        $this->post(route('tenant.branches.store'), [
            'name' => 'Sucursal Norte',
            'address' => 'Calle 1',
            'phone' => '3001234567',
            'is_active' => true,
        ])->assertRedirect(route('tenant.locations.index'));

        $branch = Branch::query()->where('name', 'Sucursal Norte')->firstOrFail();

        $this->put(route('tenant.branches.update', $branch), [
            'name' => 'Sucursal Norte 2',
            'address' => 'Calle 2',
            'phone' => '3007654321',
            'is_active' => false,
        ])->assertRedirect(route('tenant.locations.index'));

        $this->assertSame('Sucursal Norte 2', $branch->fresh()->name);
        $this->assertFalse($branch->fresh()->is_active);

        $this->post(route('tenant.warehouses.store'), [
            'branch_id' => $branch->id,
            'name' => 'Bodega Norte',
            'code' => 'BN-01',
            'is_default' => false,
        ])->assertRedirect(route('tenant.locations.index'));

        $warehouse = Warehouse::query()->where('name', 'Bodega Norte')->firstOrFail();

        $this->put(route('tenant.warehouses.update', $warehouse), [
            'branch_id' => $branch->id,
            'name' => 'Bodega Norte 2',
            'code' => 'BN-02',
            'is_default' => false,
        ])->assertRedirect(route('tenant.locations.index'));

        $this->assertSame('Bodega Norte 2', $warehouse->fresh()->name);
        $this->assertSame('BN-02', $warehouse->fresh()->code);
    }

    public function test_warehouse_names_are_unique_per_branch(): void
    {
        $branchA = $this->tenant->branches()->create(['name' => 'Sucursal A']);
        $branchB = $this->tenant->branches()->create(['name' => 'Sucursal B']);

        $this->post(route('tenant.warehouses.store'), [
            'branch_id' => $branchA->id,
            'name' => 'Bodega',
            'is_default' => false,
        ])->assertSessionHasNoErrors();

        $this->post(route('tenant.warehouses.store'), [
            'branch_id' => $branchB->id,
            'name' => 'Bodega',
            'is_default' => false,
        ])->assertSessionHasNoErrors();

        $this->post(route('tenant.warehouses.store'), [
            'branch_id' => $branchA->id,
            'name' => 'Bodega',
            'is_default' => false,
        ])->assertSessionHasErrors('name');
    }

    public function test_only_one_default_warehouse_is_kept(): void
    {
        $branch = $this->tenant->branches()->firstOrFail();
        $currentDefault = $this->tenant->warehouses()->where('is_default', true)->firstOrFail();

        $this->post(route('tenant.warehouses.store'), [
            'branch_id' => $branch->id,
            'name' => 'Bodega principal',
            'is_default' => true,
        ])->assertSessionHasNoErrors();

        $newDefault = Warehouse::query()->where('name', 'Bodega principal')->firstOrFail();

        $this->assertTrue($newDefault->is_default);
        $this->assertFalse($currentDefault->fresh()->is_default);

        $this->put(route('tenant.warehouses.update', $currentDefault), [
            'branch_id' => $currentDefault->branch_id,
            'name' => $currentDefault->name,
            'is_default' => true,
        ])->assertSessionHasNoErrors();

        $this->assertTrue($currentDefault->fresh()->is_default);
        $this->assertFalse($newDefault->fresh()->is_default);
    }

    public function test_it_rejects_a_branch_from_another_tenant(): void
    {
        $other = Tenant::factory()->create();
        $otherBranch = $other->branches()->create(['name' => 'Sucursal ajena']);

        $this->post(route('tenant.warehouses.store'), [
            'branch_id' => $otherBranch->id,
            'name' => 'Bodega ajena',
            'is_default' => false,
        ])->assertSessionHasErrors('branch_id');
    }
}
