<?php

namespace Tests\Feature\Settings;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\SubscriptionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TenantSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $plan = Plan::factory()->create(['slug' => 'basico', 'is_active' => true]);

        $this->tenant = Tenant::factory()->create();
        $this->owner = User::factory()->create();

        $this->tenant->memberships()->create([
            'user_id' => $this->owner->id,
            'role' => 'owner',
        ]);

        app(SubscriptionManager::class)->startTrial($this->tenant, $plan);
    }

    public function test_owner_can_view_the_tenant_settings(): void
    {
        $this->actingAs($this->owner)
            ->get(route('tenant.settings.edit', $this->tenant))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/tenant')
                ->where('tenant.id', $this->tenant->id)
                ->where('tenant.name', $this->tenant->name)
                ->where('onboarding', false));
    }

    public function test_owner_can_update_the_tenant_settings(): void
    {
        $this->actingAs($this->owner)
            ->put(route('tenant.settings.update', $this->tenant), [
                'name' => 'Tienda Actualizada',
                'currency' => 'COP',
                'timezone' => 'America/Bogota',
                'receipt_footer' => 'Gracias por comprar',
            ])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->tenant->refresh();

        $this->assertSame('Tienda Actualizada', $this->tenant->name);
        $this->assertSame('COP', $this->tenant->currency);
        $this->assertSame('America/Bogota', $this->tenant->timezone);

        $setting = $this->tenant->settings()->where('key', 'receipt.footer')->firstOrFail();

        $this->assertSame('Gracias por comprar', $setting->value['text']);
    }

    public function test_non_members_cannot_view_or_update_the_settings(): void
    {
        $other = User::factory()->create();

        $this->actingAs($other)
            ->get(route('tenant.settings.edit', $this->tenant))
            ->assertForbidden();

        $this->actingAs($other)
            ->put(route('tenant.settings.update', $this->tenant), [
                'name' => 'X',
                'currency' => 'USD',
                'timezone' => 'UTC',
                'receipt_footer' => '',
            ])
            ->assertForbidden();
    }

    public function test_invalid_settings_are_rejected(): void
    {
        $this->actingAs($this->owner)
            ->put(route('tenant.settings.update', $this->tenant), [
                'name' => '',
                'currency' => 'XYZ',
                'timezone' => 'Not/AZone',
                'receipt_footer' => str_repeat('a', 256),
            ])
            ->assertSessionHasErrors(['name', 'currency', 'timezone', 'receipt_footer']);
    }

    public function test_platform_admin_can_edit_any_tenant(): void
    {
        $admin = User::factory()->create(['is_platform_admin' => true]);

        $this->actingAs($admin)
            ->get(route('tenant.settings.edit', $this->tenant))
            ->assertOk();
    }
}
