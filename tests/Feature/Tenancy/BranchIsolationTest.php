<?php

namespace Tests\Feature\Tenancy;

use App\Models\Branch;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class BranchIsolationTest extends TestCase
{
    use RefreshDatabase;

    private TenantContext $context;

    protected function setUp(): void
    {
        parent::setUp();

        $this->context = app(TenantContext::class);
    }

    protected function tearDown(): void
    {
        $this->context->forget();

        parent::tearDown();
    }

    public function test_branches_and_warehouses_are_scoped_to_the_active_tenant(): void
    {
        $a = Tenant::factory()->create();
        $b = Tenant::factory()->create();

        $this->context->set($a);
        $branchA = $a->branches()->create(['name' => 'Sucursal A']);
        $a->warehouses()->create(['branch_id' => $branchA->id, 'name' => 'Almacén A']);

        $this->context->set($b);
        $branchB = $b->branches()->create(['name' => 'Sucursal B']);
        $b->warehouses()->create(['branch_id' => $branchB->id, 'name' => 'Almacén B']);

        $this->assertCount(1, Branch::all());
        $this->assertSame($b->id, Branch::first()->tenant_id);
        $this->assertCount(1, Warehouse::all());
        $this->assertSame($b->id, Warehouse::first()->tenant_id);

        $this->assertCount(1, Branch::forTenant($a)->get());
        $this->assertCount(1, Warehouse::forTenant($a)->get());
    }

    public function test_it_requires_a_tenant_context_to_create_branches(): void
    {
        $this->expectException(RuntimeException::class);

        Branch::create(['name' => 'Sin tenant']);
    }

    public function test_it_rejects_cross_tenant_creation(): void
    {
        $a = Tenant::factory()->create();
        $b = Tenant::factory()->create();
        $this->context->set($a);

        $this->expectException(RuntimeException::class);

        Branch::create([
            'tenant_id' => $b->id,
            'name' => 'Sucursal B',
        ]);
    }
}
