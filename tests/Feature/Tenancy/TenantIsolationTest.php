<?php

namespace Tests\Feature\Tenancy;

use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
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

    public function test_it_fills_the_tenant_id_from_the_active_context(): void
    {
        $tenant = Tenant::factory()->create();
        $this->context->set($tenant);

        $setting = TenantSetting::create([
            'key' => 'receipt.footer',
            'value' => ['text' => 'Gracias por su compra'],
        ]);

        $this->assertSame($tenant->id, $setting->tenant_id);
    }

    public function test_queries_are_scoped_to_the_active_tenant(): void
    {
        $a = Tenant::factory()->create();
        $b = Tenant::factory()->create();

        $this->context->set($a);
        TenantSetting::create(['key' => 'currency', 'value' => ['code' => 'COP']]);

        $this->context->set($b);
        TenantSetting::create(['key' => 'currency', 'value' => ['code' => 'USD']]);

        $this->assertCount(1, TenantSetting::all());
        $this->assertSame('USD', TenantSetting::first()->value['code']);
        $this->assertSame('COP', TenantSetting::forTenant($a)->first()->value['code']);
    }

    public function test_it_requires_an_active_tenant_to_create_records(): void
    {
        $this->expectException(RuntimeException::class);

        TenantSetting::create(['key' => 'x', 'value' => []]);
    }

    public function test_it_rejects_creating_records_for_another_tenant(): void
    {
        $a = Tenant::factory()->create();
        $b = Tenant::factory()->create();
        $this->context->set($a);

        $this->expectException(RuntimeException::class);

        TenantSetting::create([
            'tenant_id' => $b->id,
            'key' => 'x',
            'value' => [],
        ]);
    }

    public function test_it_prevents_changing_the_tenant_id(): void
    {
        $a = Tenant::factory()->create();
        $b = Tenant::factory()->create();
        $this->context->set($a);

        $setting = TenantSetting::create(['key' => 'x', 'value' => []]);
        $setting->tenant_id = $b->id;

        $this->expectException(RuntimeException::class);

        $setting->save();
    }
}
