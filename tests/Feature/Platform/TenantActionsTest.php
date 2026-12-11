<?php

namespace Tests\Feature\Platform;

use App\Enums\SubscriptionStatus;
use App\Filament\Resources\Tenants\Pages\CreateTenant;
use App\Filament\Resources\Tenants\Pages\ListTenants;
use App\Mail\SubscriptionActivatedMail;
use App\Mail\TenantSuspendedMail;
use App\Mail\TrialExtendedMail;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\SubscriptionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class TenantActionsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['is_platform_admin' => true]);

        Mail::fake();
    }

    private function addOwner(Tenant $tenant): void
    {
        $owner = User::factory()->create();

        $tenant->memberships()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
        ]);
    }

    public function test_admin_can_extend_a_trial_from_the_tenant_table(): void
    {
        $plan = Plan::factory()->create(['slug' => 'basico']);
        $tenant = Tenant::factory()->create(['trial_ends_at' => now()->addDays(2)]);
        app(SubscriptionManager::class)->startTrial($tenant, $plan);
        $this->addOwner($tenant);

        $previous = $tenant->fresh()->trial_ends_at;

        Livewire::actingAs($this->admin)
            ->test(ListTenants::class)
            ->callTableAction('extendTrial', $tenant, ['days' => 7])
            ->assertHasNoTableActionErrors();

        $this->assertTrue($tenant->fresh()->trial_ends_at->equalTo($previous->copy()->addDays(7)));
        Mail::assertQueued(TrialExtendedMail::class, 1);
    }

    public function test_admin_can_activate_a_subscription_from_the_tenant_table(): void
    {
        $plan = Plan::factory()->create();
        $tenant = Tenant::factory()->create();
        app(SubscriptionManager::class)->startTrial($tenant, $plan);
        $this->addOwner($tenant);

        Livewire::actingAs($this->admin)
            ->test(ListTenants::class)
            ->callTableAction('activate', $tenant, ['plan_id' => $plan->id])
            ->assertHasNoTableActionErrors();

        $this->assertSame(SubscriptionStatus::Active, $tenant->fresh()->subscription->status);
        $this->assertSame('active', $tenant->fresh()->status);
        Mail::assertQueued(SubscriptionActivatedMail::class, 1);
    }

    public function test_admin_can_suspend_a_tenant_from_the_tenant_table(): void
    {
        $plan = Plan::factory()->create();
        $tenant = Tenant::factory()->create();
        app(SubscriptionManager::class)->startTrial($tenant, $plan);
        $this->addOwner($tenant);

        Livewire::actingAs($this->admin)
            ->test(ListTenants::class)
            ->callTableAction('suspend', $tenant)
            ->assertHasNoTableActionErrors();

        $this->assertSame('suspended', $tenant->fresh()->status);
        $this->assertSame(SubscriptionStatus::Suspended, $tenant->fresh()->subscription->status);
        Mail::assertQueued(TenantSuspendedMail::class, 1);
    }

    public function test_creating_a_tenant_from_the_panel_provisions_defaults(): void
    {
        Livewire::actingAs($this->admin)
            ->test(CreateTenant::class)
            ->fillForm([
                'name' => 'Nueva Tienda',
                'slug' => 'nueva-tienda',
                'status' => 'active',
                'timezone' => 'UTC',
                'currency' => 'USD',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $tenant = Tenant::query()->where('slug', 'nueva-tienda')->firstOrFail();

        $this->assertDatabaseHas('branches', [
            'tenant_id' => $tenant->id,
            'name' => 'Sucursal principal',
        ]);

        $this->assertDatabaseHas('warehouses', [
            'tenant_id' => $tenant->id,
            'name' => 'Almacén principal',
        ]);
    }
}
