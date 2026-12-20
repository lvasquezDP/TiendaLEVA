<?php

namespace Tests\Feature\Tenancy;

use App\Models\Tenant;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_pos_shell_renders_for_an_active_tenant(): void
    {
        $tenant = Tenant::factory()->create(['name' => 'Tienda POS', 'currency' => 'MXN']);
        app(TenantProvisioner::class)->provision($tenant);

        $this->withHeader('X-Tenant', $tenant->slug)
            ->get('/pos')
            ->assertOk()
            ->assertViewIs('pos')
            ->assertSee('id="pos-root"', false)
            ->assertSee('data-tenant-slug="'.$tenant->slug.'"', false)
            ->assertSee('data-currency="MXN"', false)
            ->assertSee('Tienda POS')
            ->assertSee('/pos/manifest.webmanifest', false);
    }

    public function test_pos_spa_fallback_renders_the_same_shell(): void
    {
        $tenant = Tenant::factory()->create();
        app(TenantProvisioner::class)->provision($tenant);

        $this->withHeader('X-Tenant', $tenant->slug)
            ->get('/pos/ventas/123')
            ->assertOk()
            ->assertViewIs('pos')
            ->assertSee('id="pos-root"', false);
    }

    public function test_pos_requires_a_tenant(): void
    {
        $this->get('/pos')->assertNotFound();
    }

    public function test_suspended_tenants_cannot_open_the_pos(): void
    {
        Tenant::factory()->create(['slug' => 'pausada', 'status' => 'suspended']);

        $this->withHeader('X-Tenant', 'pausada')
            ->get('/pos')
            ->assertNotFound();
    }

    public function test_pwa_assets_are_published(): void
    {
        $this->assertFileExists(resource_path('pos/manifest.webmanifest'));
        $this->assertFileExists(resource_path('pos/sw.js'));
        $this->assertFileExists(resource_path('pos/icon.svg'));
        $this->assertDirectoryDoesNotExist(public_path('pos'));

        $manifest = json_decode((string) file_get_contents(resource_path('pos/manifest.webmanifest')), true);

        $this->assertSame('/pos', $manifest['start_url']);
        $this->assertSame('/pos/', $manifest['scope']);
        $this->assertSame('standalone', $manifest['display']);
    }

    public function test_pwa_assets_are_served_with_expected_headers(): void
    {
        $tenant = Tenant::factory()->create();
        app(TenantProvisioner::class)->provision($tenant);

        $this->withHeader('X-Tenant', $tenant->slug)
            ->get('/pos/manifest.webmanifest')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json');

        $this->withHeader('X-Tenant', $tenant->slug)
            ->get('/pos/sw.js')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/javascript; charset=utf-8')
            ->assertHeader('Service-Worker-Allowed', '/pos/');

        $this->withHeader('X-Tenant', $tenant->slug)
            ->get('/pos/icon.svg')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml');
    }
}
