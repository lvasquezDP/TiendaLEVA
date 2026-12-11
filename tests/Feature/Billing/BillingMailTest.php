<?php

namespace Tests\Feature\Billing;

use App\Mail\SubscriptionActivatedMail;
use App\Mail\TenantSuspendedMail;
use App\Mail\TenantWelcomeMail;
use App\Mail\TrialEndingSoonMail;
use App\Mail\TrialExtendedMail;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\SubscriptionManager;
use App\Support\TenantUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_billing_mails_render(): void
    {
        $plan = Plan::factory()->create(['name' => 'Plan Básico']);
        $tenant = Tenant::factory()->create(['trial_ends_at' => now()->addDays(5)]);
        $user = User::factory()->create();

        $subscription = app(SubscriptionManager::class)->startTrial($tenant, $plan);

        $this->assertStringContainsString('Bienvenido', (new TenantWelcomeMail($tenant, $user, 14))->render());
        $this->assertStringContainsString('extendida', (new TrialExtendedMail($tenant, $user, 7))->render());
        $this->assertStringContainsString('activada', (new SubscriptionActivatedMail($tenant, $user, $subscription))->render());
        $this->assertStringContainsString('suspendida', (new TenantSuspendedMail($tenant, $user))->render());
        $this->assertStringContainsString('termina', (new TrialEndingSoonMail($tenant, $user, 3))->render());
    }

    public function test_tenant_url_keeps_the_app_port_in_local(): void
    {
        config([
            'app.url' => 'http://localhost:8000',
            'tenancy.central_domain' => 'localhost',
        ]);

        $tenant = Tenant::factory()->create(['slug' => 'demo', 'domain' => null]);

        $this->assertSame('http://demo.localhost:8000', TenantUrl::for($tenant));
        $this->assertSame('http://demo.localhost:8000/app', TenantUrl::app($tenant));

        $tenant->update(['domain' => 'demo.localhost']);

        $this->assertSame('http://demo.localhost:8000', TenantUrl::for($tenant->fresh()));
    }
}
