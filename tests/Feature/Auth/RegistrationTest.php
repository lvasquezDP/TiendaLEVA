<?php

namespace Tests\Feature\Auth;

use App\Enums\SubscriptionStatus;
use App\Mail\TenantWelcomeMail;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Plan::factory()->create([
            'slug' => (string) config('billing.default_plan_slug'),
            'is_active' => true,
        ]);

        Mail::fake();
    }

    private function onboardingUrl(Tenant $tenant): string
    {
        return TenantUrl::app($tenant).'?onboarding=1';
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('auth/register'));
    }

    public function test_new_users_can_register_and_create_their_store(): void
    {
        $response = $this->post('/register', [
            'name' => 'Ana Pérez',
            'store_name' => 'Mi Tienda',
            'store_slug' => 'mi-tienda',
            'email' => 'ana@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertSessionHas('success');
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'ana@example.com')->firstOrFail();
        $tenant = Tenant::query()->where('slug', 'mi-tienda')->firstOrFail();

        $this->assertTenantHandoff($response, $tenant, $this->onboardingUrl($tenant));
        Mail::assertQueued(TenantWelcomeMail::class, 1);

        $this->assertSame('Mi Tienda', $tenant->name);
        $this->assertSame('active', $tenant->status);
        $this->assertSame('MXN', $tenant->currency);
        $this->assertSame('America/Mexico_City', $tenant->timezone);
        $this->assertNotNull($tenant->trial_ends_at);
        $this->assertEqualsWithDelta(14, now()->diffInDays($tenant->trial_ends_at, false), 0.01);

        $this->assertDatabaseHas('memberships', [
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => 'owner',
        ]);

        $this->assertDatabaseHas('branches', [
            'tenant_id' => $tenant->id,
            'name' => 'Sucursal principal',
        ]);

        $this->assertDatabaseHas('warehouses', [
            'tenant_id' => $tenant->id,
            'name' => 'Almacén principal',
            'is_default' => true,
        ]);

        $subscription = $tenant->subscription()->firstOrFail();

        $this->assertSame(SubscriptionStatus::Trialing, $subscription->status);
        $this->assertNotNull($subscription->plan_id);
        $this->assertNotNull($subscription->current_period_end);
        $this->assertTrue($subscription->current_period_end->equalTo($tenant->trial_ends_at));
    }

    public function test_it_generates_a_slug_from_the_store_name(): void
    {
        $response = $this->post('/register', [
            'name' => 'Ana Pérez',
            'store_name' => 'Mi Tienda',
            'email' => 'ana@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $tenant = Tenant::query()->where('slug', 'mi-tienda')->firstOrFail();

        $this->assertTenantHandoff($response, $tenant, $this->onboardingUrl($tenant));
    }

    public function test_it_normalizes_a_manual_slug(): void
    {
        $response = $this->post('/register', [
            'name' => 'Ana Pérez',
            'store_name' => 'Mi Tienda',
            'store_slug' => 'Mi Tienda!',
            'email' => 'ana@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $tenant = Tenant::query()->where('slug', 'mi-tienda')->firstOrFail();

        $this->assertTenantHandoff($response, $tenant, $this->onboardingUrl($tenant));
    }

    public function test_it_rejects_reserved_slugs(): void
    {
        $this->post('/register', [
            'name' => 'Ana Pérez',
            'store_name' => 'Mi Tienda',
            'store_slug' => 'admin',
            'email' => 'ana@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors('store_slug');

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('tenants', 0);
    }

    public function test_it_rejects_duplicate_slugs(): void
    {
        Tenant::factory()->create(['slug' => 'mi-tienda']);

        $this->post('/register', [
            'name' => 'Ana Pérez',
            'store_name' => 'Mi Tienda',
            'store_slug' => 'mi-tienda',
            'email' => 'ana@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors('store_slug');

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_it_requires_a_store_name(): void
    {
        $this->post('/register', [
            'name' => 'Ana Pérez',
            'store_name' => '',
            'store_slug' => 'mi-tienda',
            'email' => 'ana@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors('store_name');

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_registered_user_can_log_in_with_their_password(): void
    {
        $this->post('/register', [
            'name' => 'Ana Pérez',
            'store_name' => 'Mi Tienda',
            'store_slug' => 'mi-tienda',
            'email' => 'ana@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        Auth::logout();

        $tenant = Tenant::query()->where('slug', 'mi-tienda')->firstOrFail();
        $login = $this->post('/login', [
            'email' => 'ana@example.com',
            'password' => 'password',
        ]);

        $this->assertTenantHandoff($login, $tenant, TenantUrl::app($tenant));

        $this->assertAuthenticated();
    }
}
