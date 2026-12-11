<?php

namespace Tests\Feature\Billing;

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Tenant;
use App\Services\Billing\SubscriptionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_start_trial_creates_a_trialing_subscription(): void
    {
        $plan = Plan::factory()->create(['slug' => 'basico', 'is_active' => true]);
        $tenant = Tenant::factory()->create(['trial_ends_at' => null]);

        $subscription = app(SubscriptionManager::class)->startTrial($tenant);

        $this->assertSame(SubscriptionStatus::Trialing, $subscription->status);
        $this->assertSame($plan->id, $subscription->plan_id);
        $this->assertSame('active', $tenant->fresh()->status);
        $this->assertNotNull($tenant->fresh()->trial_ends_at);
        $this->assertEqualsWithDelta(14, now()->diffInDays($tenant->fresh()->trial_ends_at, false), 0.01);
    }

    public function test_extend_trial_adds_days_from_the_current_end(): void
    {
        Plan::factory()->create(['slug' => 'basico', 'is_active' => true]);
        $tenant = Tenant::factory()->create(['trial_ends_at' => now()->addDays(5)]);
        $manager = app(SubscriptionManager::class);
        $manager->startTrial($tenant);

        $previousEnd = $tenant->fresh()->trial_ends_at;

        $subscription = $manager->extendTrial($tenant, 7);

        $this->assertTrue($tenant->fresh()->trial_ends_at->equalTo($previousEnd->copy()->addDays(7)));
        $this->assertSame(SubscriptionStatus::Trialing, $subscription->status);
        $this->assertTrue($subscription->current_period_end->equalTo($tenant->fresh()->trial_ends_at));
    }

    public function test_activate_sets_active_subscription_and_clears_trial(): void
    {
        Plan::factory()->create(['slug' => 'basico', 'is_active' => true]);
        $plan = Plan::factory()->create();
        $tenant = Tenant::factory()->create(['trial_ends_at' => now()->addDays(5)]);
        $manager = app(SubscriptionManager::class);
        $manager->startTrial($tenant);

        $subscription = $manager->activate($tenant, $plan);

        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame($plan->id, $subscription->plan_id);
        $this->assertSame('active', $tenant->fresh()->status);
        $this->assertNull($tenant->fresh()->trial_ends_at);
        $this->assertNotNull($subscription->current_period_end);
        $this->assertTrue($subscription->current_period_end->isFuture());
    }

    public function test_suspend_suspends_tenant_and_subscription(): void
    {
        Plan::factory()->create(['slug' => 'basico', 'is_active' => true]);
        $tenant = Tenant::factory()->create();
        $manager = app(SubscriptionManager::class);
        $manager->startTrial($tenant);

        $subscription = $manager->suspend($tenant);

        $this->assertSame('suspended', $tenant->fresh()->status);
        $this->assertSame(SubscriptionStatus::Suspended, $subscription->status);
    }
}
