<?php

namespace Tests\Feature\Tenancy;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TenantWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_access_the_tenant_workspace(): void
    {
        [$tenant, $owner] = $this->tenantWithOwner();

        $this->actingAs($owner)
            ->withHeader('X-Tenant', $tenant->slug)
            ->get('/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('tenant/dashboard'));
    }

    public function test_workspace_requires_a_tenant(): void
    {
        [, $owner] = $this->tenantWithOwner();

        $this->actingAs($owner)->get('/app')->assertNotFound();
    }

    public function test_non_members_cannot_access_the_workspace(): void
    {
        [$tenant] = $this->tenantWithOwner();
        $other = User::factory()->create();

        $this->actingAs($other)
            ->withHeader('X-Tenant', $tenant->slug)
            ->get('/app')
            ->assertForbidden();
    }

    public function test_platform_admin_can_access_any_workspace(): void
    {
        [$tenant] = $this->tenantWithOwner();
        $admin = User::factory()->create(['is_platform_admin' => true]);

        $this->actingAs($admin)
            ->withHeader('X-Tenant', $tenant->slug)
            ->get('/app')
            ->assertOk();
    }

    public function test_module_placeholders_are_available(): void
    {
        [$tenant, $owner] = $this->tenantWithOwner();

        foreach (['products', 'inventory', 'suppliers', 'purchases'] as $module) {
            $this->actingAs($owner)
                ->withHeader('X-Tenant', $tenant->slug)
                ->get('/app/'.$module)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('tenant/module'));
        }
    }

    /**
     * @return array{0: Tenant, 1: User}
     */
    private function tenantWithOwner(): array
    {
        $tenant = Tenant::factory()->create();
        $owner = User::factory()->create();

        $tenant->memberships()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
        ]);

        app(TenantProvisioner::class)->provision($tenant);

        return [$tenant, $owner];
    }
}
