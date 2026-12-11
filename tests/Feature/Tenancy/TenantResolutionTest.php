<?php

namespace Tests\Feature\Tenancy;

use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TenantResolutionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('tenant.required')->get('/_test/tenant', function () {
            return response()->json([
                'slug' => app(TenantContext::class)->get()?->slug,
            ]);
        });
    }

    public function test_it_resolves_a_tenant_from_a_subdomain(): void
    {
        Tenant::factory()->create(['slug' => 'demo']);

        $this->get('http://demo.localhost/_test/tenant')
            ->assertOk()
            ->assertJson(['slug' => 'demo']);
    }

    public function test_it_resolves_a_tenant_from_the_header_in_local_environments(): void
    {
        Tenant::factory()->create(['slug' => 'acme']);

        $this->withHeader('X-Tenant', 'acme')
            ->get('/_test/tenant')
            ->assertOk()
            ->assertJson(['slug' => 'acme']);
    }

    public function test_it_matches_a_custom_domain(): void
    {
        Tenant::factory()->create(['slug' => 'shop', 'domain' => 'mitienda.test']);

        $this->get('http://mitienda.test/_test/tenant')
            ->assertOk()
            ->assertJson(['slug' => 'shop']);
    }

    public function test_the_central_domain_has_no_tenant(): void
    {
        $this->get('http://localhost/_test/tenant')->assertNotFound();
    }

    public function test_suspended_tenants_are_not_resolved(): void
    {
        Tenant::factory()->create(['slug' => 'paused', 'status' => 'suspended']);

        $this->get('http://paused.localhost/_test/tenant')->assertNotFound();
    }
}
