<?php

namespace Tests\Feature\Tenancy;

use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TenantTeamManagementTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private Membership $ownerMembership;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->owner = User::factory()->create(['name' => 'Dueño Original', 'email' => 'owner@example.test']);
        $this->ownerMembership = $this->tenant->memberships()->create([
            'user_id' => $this->owner->id,
            'role' => 'owner',
        ]);

        app(TenantProvisioner::class)->provision($this->tenant);

        $this->actingAs($this->owner);
        $this->withHeader('X-Tenant', $this->tenant->slug);
    }

    public function test_owner_can_view_team_and_add_new_or_existing_members(): void
    {
        $this->get(route('tenant.team.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/team/index')
                ->has('members', 1)
                ->where('members.0.email', 'owner@example.test')
                ->where('members.0.role', 'owner')
                ->where('members.0.is_owner', true)
                ->has('roles', 4)
                ->where('canManageOwners', true)
                ->where('tenantRole', 'owner'));

        $this->post(route('tenant.team.store'), [
            'name' => 'Cajera Nueva',
            'email' => 'Cajera@Example.test',
            'password' => 'secret1234',
            'role' => 'cashier',
        ])->assertRedirect(route('tenant.team.index'))->assertSessionHas('success');

        $cashier = User::query()->where('email', 'cajera@example.test')->firstOrFail();
        $this->assertSame('Cajera Nueva', $cashier->name);
        $this->assertTrue(Hash::check('secret1234', $cashier->password));
        $this->assertSame('cashier', $this->tenant->memberships()->where('user_id', $cashier->id)->value('role'));

        $existing = User::factory()->create(['name' => 'Almacenista Existente', 'email' => 'almacen@example.test']);

        $this->post(route('tenant.team.store'), [
            'name' => 'Nombre ignorado',
            'email' => 'ALMACEN@example.test',
            'password' => '',
            'role' => 'warehouse',
        ])->assertRedirect(route('tenant.team.index'));

        $this->assertSame('Almacenista Existente', $existing->fresh()->name);
        $this->assertSame('warehouse', $this->tenant->memberships()->where('user_id', $existing->id)->value('role'));

        $this->post(route('tenant.team.store'), [
            'name' => 'Duplicado',
            'email' => 'cajera@example.test',
            'password' => 'secret1234',
            'role' => 'cashier',
        ])->assertSessionHasErrors('email');

        $this->post(route('tenant.team.store'), [
            'name' => 'Sin contraseña',
            'email' => 'nuevo@example.test',
            'password' => '',
            'role' => 'cashier',
        ])->assertSessionHasErrors('password');

        $this->post(route('tenant.team.store'), [
            'name' => 'Rol inválido',
            'email' => 'invalido@example.test',
            'password' => 'secret1234',
            'role' => 'superadmin',
        ])->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'nuevo@example.test']);
        $this->assertDatabaseMissing('users', ['email' => 'invalido@example.test']);
    }

    public function test_admin_can_manage_non_owner_members_but_never_owners(): void
    {
        $admin = User::factory()->create();
        $this->tenant->memberships()->create(['user_id' => $admin->id, 'role' => 'admin']);

        $this->actingAs($admin);

        $this->post(route('tenant.team.store'), [
            'name' => 'Cajero Admin',
            'email' => 'cajero@example.test',
            'password' => 'secret1234',
            'role' => 'cashier',
        ])->assertRedirect(route('tenant.team.index'));

        $cashierMembership = $this->tenant->memberships()
            ->where('user_id', User::query()->where('email', 'cajero@example.test')->value('id'))
            ->firstOrFail();

        $this->post(route('tenant.team.store'), [
            'name' => 'Otro Dueño',
            'email' => 'otro-owner@example.test',
            'password' => 'secret1234',
            'role' => 'owner',
        ])->assertSessionHasErrors('role');

        $this->put(route('tenant.team.update', $this->ownerMembership->id), ['role' => 'admin'])
            ->assertSessionHasErrors('role');
        $this->delete(route('tenant.team.destroy', $this->ownerMembership->id))
            ->assertSessionHasErrors('member');

        $this->put(route('tenant.team.update', $cashierMembership->id), ['role' => 'warehouse'])
            ->assertRedirect(route('tenant.team.index'));
        $this->assertSame('warehouse', $cashierMembership->fresh()->role);

        $adminMembership = $this->tenant->memberships()->where('user_id', $admin->id)->firstOrFail();

        $this->put(route('tenant.team.update', $adminMembership->id), ['role' => 'cashier'])
            ->assertSessionHasErrors('member');
        $this->delete(route('tenant.team.destroy', $adminMembership->id))
            ->assertSessionHasErrors('member');

        $this->delete(route('tenant.team.destroy', $cashierMembership->id))
            ->assertRedirect(route('tenant.team.index'));
        $this->assertNull($cashierMembership->fresh());
        $this->assertNotNull(User::query()->where('email', 'cajero@example.test')->first());
    }

    public function test_owner_role_guards_protect_self_and_last_owner(): void
    {
        $this->put(route('tenant.team.update', $this->ownerMembership->id), ['role' => 'admin'])
            ->assertSessionHasErrors('member');
        $this->delete(route('tenant.team.destroy', $this->ownerMembership->id))
            ->assertSessionHasErrors('member');

        $platformAdmin = User::factory()->create(['is_platform_admin' => true]);

        $this->actingAs($platformAdmin);
        $this->put(route('tenant.team.update', $this->ownerMembership->id), ['role' => 'admin'])
            ->assertSessionHasErrors('role');
        $this->delete(route('tenant.team.destroy', $this->ownerMembership->id))
            ->assertSessionHasErrors('member');

        $secondOwner = User::factory()->create();
        $secondOwnerMembership = $this->tenant->memberships()->create(['user_id' => $secondOwner->id, 'role' => 'owner']);

        $this->actingAs($this->owner);
        $this->put(route('tenant.team.update', $secondOwnerMembership->id), ['role' => 'admin'])
            ->assertRedirect(route('tenant.team.index'));
        $this->assertSame('admin', $secondOwnerMembership->fresh()->role);
        $this->assertSame('owner', $this->ownerMembership->fresh()->role);
    }

    public function test_roles_enforce_module_permissions_in_the_backoffice(): void
    {
        $cashier = User::factory()->create();
        $this->tenant->memberships()->create(['user_id' => $cashier->id, 'role' => 'cashier']);

        $this->actingAs($cashier)
            ->get('/app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('tenantRole', 'cashier')
                ->where('tenantPermissions', [
                    'workspace.view',
                    'catalog.view',
                    'sales.view',
                    'returns.view',
                    'returns.manage',
                    'discounts.apply',
                    'cash-sessions.view',
                    'support.view',
                ]));

        $this->actingAs($cashier)->get('/app/products')->assertOk();
        $this->actingAs($cashier)->get('/app/categories')->assertOk();
        $this->actingAs($cashier)->get('/app/taxes')->assertOk();
        $this->actingAs($cashier)->get('/app/sales')->assertOk();
        $this->actingAs($cashier)->get('/app/credit-notes')->assertOk();
        $this->actingAs($cashier)->get('/app/cash-sessions')->assertOk();
        $this->actingAs($cashier)->get('/app/support')->assertOk();
        $this->actingAs($cashier)->get('/app/reports')->assertForbidden();
        $this->actingAs($cashier)->get(route('tenant.reports.export', ['section' => 'summary']))->assertForbidden();
        $this->actingAs($cashier)->get('/app/products/create')->assertForbidden();
        $this->actingAs($cashier)->post('/app/products', [])->assertForbidden();
        $this->actingAs($cashier)->get('/app/inventory')->assertForbidden();
        $this->actingAs($cashier)->get('/app/inventory/movements')->assertForbidden();
        $this->actingAs($cashier)->get('/app/suppliers')->assertForbidden();
        $this->actingAs($cashier)->get('/app/purchases')->assertForbidden();
        $this->actingAs($cashier)->get('/app/supplier-documents')->assertForbidden();
        $this->actingAs($cashier)->get('/app/team')->assertForbidden();
        $this->actingAs($cashier)->get('/app/pos-devices')->assertForbidden();
        $this->actingAs($cashier)->get('/app/locations')->assertForbidden();
        $this->actingAs($cashier)->get(route('tenant.settings.edit', $this->tenant))->assertForbidden();

        $warehouse = User::factory()->create();
        $this->tenant->memberships()->create(['user_id' => $warehouse->id, 'role' => 'warehouse']);

        $this->actingAs($warehouse)->get('/app')->assertOk();
        $this->actingAs($warehouse)->get('/app/products')->assertOk();
        $this->actingAs($warehouse)->get('/app/products/create')->assertOk();
        $this->actingAs($warehouse)->get('/app/inventory')->assertOk();
        $this->actingAs($warehouse)->get('/app/inventory/movements')->assertOk();
        $this->actingAs($warehouse)->get('/app/suppliers')->assertOk();
        $this->actingAs($warehouse)->get('/app/purchases')->assertOk();
        $this->actingAs($warehouse)->get('/app/supplier-documents')->assertOk();
        $this->actingAs($warehouse)->get('/app/support')->assertOk();
        $this->actingAs($warehouse)->get('/app/sales')->assertForbidden();
        $this->actingAs($warehouse)->get('/app/credit-notes')->assertForbidden();
        $this->actingAs($warehouse)->get('/app/cash-sessions')->assertForbidden();
        $this->actingAs($warehouse)->get('/app/reports')->assertForbidden();
        $this->actingAs($warehouse)->get(route('tenant.reports.export', ['section' => 'summary']))->assertForbidden();
        $this->actingAs($warehouse)->get('/app/team')->assertForbidden();
        $this->actingAs($warehouse)->get('/app/pos-devices')->assertForbidden();
        $this->actingAs($warehouse)->get('/app/locations')->assertForbidden();

        $admin = User::factory()->create();
        $this->tenant->memberships()->create(['user_id' => $admin->id, 'role' => 'admin']);

        $this->actingAs($admin)->get('/app/team')->assertOk();
        $this->actingAs($admin)->get('/app/pos-devices')->assertOk();
        $this->actingAs($admin)->get('/app/locations')->assertOk();
        $this->actingAs($admin)->get('/app/products/create')->assertOk();
        $this->actingAs($admin)->get('/app/sales')->assertOk();
        $this->actingAs($admin)->get('/app/credit-notes')->assertOk();
        $this->actingAs($admin)->get('/app/cash-sessions')->assertOk();
        $this->actingAs($admin)->get('/app/reports')->assertOk();
        $this->actingAs($admin)->get(route('tenant.reports.export', ['section' => 'summary']))->assertOk();
        $this->actingAs($admin)->get(route('tenant.settings.edit', $this->tenant))->assertOk();

        $platformAdmin = User::factory()->create(['is_platform_admin' => true]);
        $this->actingAs($platformAdmin)
            ->get('/app/team')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('tenantRole', 'owner')->where('canManageOwners', true));
    }

    public function test_team_changes_are_isolated_between_tenants(): void
    {
        $tenantB = Tenant::factory()->create();
        $ownerB = User::factory()->create();
        $tenantB->memberships()->create(['user_id' => $ownerB->id, 'role' => 'owner']);
        $memberB = User::factory()->create();
        $membershipB = $tenantB->memberships()->create(['user_id' => $memberB->id, 'role' => 'cashier']);

        $this->put(route('tenant.team.update', $membershipB->id), ['role' => 'admin'])->assertNotFound();
        $this->put(route('tenant.team.pos-pin.update', $membershipB->id), ['pin' => '1234'])->assertNotFound();
        $this->delete(route('tenant.team.destroy', $membershipB->id))->assertNotFound();
        $this->assertSame('cashier', $membershipB->fresh()->role);
        $this->assertNull($membershipB->fresh()->pos_pin_hash);

        $this->get(route('tenant.team.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('members', 1));

        $this->actingAs($memberB)
            ->withHeader('X-Tenant', $this->tenant->slug)
            ->get('/app/team')
            ->assertForbidden();
    }
}
