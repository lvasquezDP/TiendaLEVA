<?php

namespace Tests\Feature\Tenancy;

use App\Models\Tenant;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantProvisionerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_default_branch_and_warehouse(): void
    {
        $tenant = Tenant::factory()->create();

        app(TenantProvisioner::class)->provision($tenant);

        $this->assertDatabaseHas('branches', [
            'tenant_id' => $tenant->id,
            'name' => 'Sucursal principal',
        ]);

        $this->assertDatabaseHas('warehouses', [
            'tenant_id' => $tenant->id,
            'name' => 'Almacén principal',
            'is_default' => true,
        ]);
    }

    public function test_it_is_idempotent(): void
    {
        $tenant = Tenant::factory()->create();
        $provisioner = app(TenantProvisioner::class);

        $provisioner->provision($tenant);
        $provisioner->provision($tenant);

        $this->assertSame(1, $tenant->branches()->count());
        $this->assertSame(1, $tenant->warehouses()->count());
    }
}
