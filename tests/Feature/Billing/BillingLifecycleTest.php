<?php

namespace Tests\Feature\Billing;

use App\Enums\SubscriptionStatus;
use App\Mail\PaymentFailedMail;
use App\Mail\ScheduledReportMail;
use App\Mail\SubscriptionCanceledMail;
use App\Mail\TenantSuspendedMail;
use App\Models\Plan;
use App\Models\ReportScheduleRun;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\SubscriptionManager;
use App\Services\Reports\ReportScheduleService;
use App\Services\Tenancy\TenantProvisioner;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BillingLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @return array{0: Tenant, 1: User, 2: Plan}
     */
    private function tenantWithTrial(array $planAttributes = []): array
    {
        $plan = Plan::factory()->create(array_merge([
            'name' => 'Plan Básico',
            'slug' => 'basico',
            'is_active' => true,
        ], $planAttributes));

        $tenant = Tenant::factory()->create([
            'trial_ends_at' => now()->subDay(),
        ]);
        $owner = User::factory()->create(['email' => 'duena@example.test']);

        $tenant->memberships()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
        ]);

        app(TenantProvisioner::class)->provision($tenant);
        app(SubscriptionManager::class)->startTrial($tenant, $plan);

        return [$tenant, $owner, $plan];
    }

    public function test_expired_trial_moves_to_past_due_with_grace_then_suspends_after_expiry(): void
    {
        Carbon::setTestNow('2026-12-22 10:00:00');
        Mail::fake();

        [$tenant, , $plan] = $this->tenantWithTrial();
        $manager = app(SubscriptionManager::class);

        $this->assertSame(SubscriptionStatus::Trialing, $tenant->subscription->status);

        $first = $manager->processScheduledBilling();
        $subscription = $tenant->fresh()->subscription;

        $this->assertSame(1, $first['trial_past_due']);
        $this->assertSame(0, $first['suspended']);
        $this->assertSame(SubscriptionStatus::PastDue, $subscription->status);
        $this->assertSame('trial_expired', $subscription->provider_status);
        $this->assertSame('active', $tenant->fresh()->status);
        $this->assertTrue($subscription->grace_ends_at->equalTo(Carbon::parse('2026-12-26 10:00:00')));
        Mail::assertQueued(PaymentFailedMail::class, 1);

        // Still inside the 5-day grace period: not suspended.
        $second = $manager->processScheduledBilling(Carbon::parse('2026-12-25 10:00:00'));
        $this->assertSame(0, $second['suspended']);
        $this->assertSame(SubscriptionStatus::PastDue, $tenant->fresh()->subscription->status);
        $this->assertSame('active', $tenant->fresh()->status);
        Mail::assertQueued(TenantSuspendedMail::class, 0);

        // Grace expired: tenant and subscription are suspended and notified once.
        Carbon::setTestNow('2026-12-26 10:00:01');
        $third = $manager->processScheduledBilling();
        $this->assertSame(1, $third['suspended']);
        $this->assertSame(SubscriptionStatus::Suspended, $tenant->fresh()->subscription->status);
        $this->assertSame('suspended', $tenant->fresh()->status);
        Mail::assertQueued(TenantSuspendedMail::class, 1);
        Mail::assertNotQueued(SubscriptionCanceledMail::class);

        $fourth = $manager->processScheduledBilling();
        $this->assertSame(0, $fourth['suspended']);
        Mail::assertQueued(TenantSuspendedMail::class, 1);
        $this->assertSame($plan->id, $tenant->fresh()->subscription->plan_id);
    }

    public function test_cancel_at_period_end_only_cancels_once_the_period_ends(): void
    {
        Carbon::setTestNow('2026-12-22 10:00:00');
        Mail::fake();

        [$tenant, , $plan] = $this->tenantWithTrial();

        $subscription = app(SubscriptionManager::class)->activateFromProvider(
            $tenant->fresh(),
            $plan,
            'stripe',
            'cus_1',
            'sub_1',
            now()->subDays(5),
            now()->addHour(),
            'active',
        );

        $subscription->update(['cancel_at_period_end' => true]);
        Mail::fake();

        $before = app(SubscriptionManager::class)->processScheduledBilling();
        $this->assertSame(0, $before['canceled']);
        $this->assertSame(SubscriptionStatus::Active, $tenant->fresh()->subscription->status);
        $this->assertSame('active', $tenant->fresh()->status);

        Carbon::setTestNow('2026-12-22 11:00:01');
        $after = app(SubscriptionManager::class)->processScheduledBilling();

        $subscription = $tenant->fresh()->subscription;

        $this->assertSame(1, $after['canceled']);
        $this->assertSame(SubscriptionStatus::Canceled, $subscription->status);
        $this->assertSame('canceled', $subscription->provider_status);
        $this->assertFalse($subscription->cancel_at_period_end);
        $this->assertNotNull($subscription->canceled_at);
        $this->assertSame('suspended', $tenant->fresh()->status);
        Mail::assertQueued(SubscriptionCanceledMail::class, 1);

        $again = app(SubscriptionManager::class)->processScheduledBilling();
        $this->assertSame(0, $again['canceled']);
        Mail::assertQueued(SubscriptionCanceledMail::class, 1);
    }

    public function test_billing_command_processes_expired_trials(): void
    {
        Carbon::setTestNow('2026-12-22 10:00:00');
        Mail::fake();

        [$tenant] = $this->tenantWithTrial();

        $this->artisan('billing:process-subscriptions')->assertSuccessful();

        $this->assertSame(SubscriptionStatus::PastDue, $tenant->fresh()->subscription->status);
        Mail::assertQueued(PaymentFailedMail::class, 1);
    }

    public function test_scheduled_report_sending_is_skipped_when_the_plan_disables_the_feature(): void
    {
        Carbon::setTestNow('2026-12-22 10:00:00');
        Mail::fake();

        [$tenant, $owner, $plan] = $this->tenantWithTrial(['features' => []]);

        $schedule = $tenant->reportSchedules()->create([
            'name' => 'Reporte diario',
            'enabled' => true,
            'frequency' => 'daily',
            'send_time' => '09:00',
            'include_owners' => true,
            'content_mode' => 'custom',
            'sections' => ['summary'],
            'formats' => ['csv'],
        ]);

        $service = app(ReportScheduleService::class);

        $this->assertNull($service->sendScheduled($schedule, Carbon::now($tenant->timezone)));
        $this->assertSame(0, ReportScheduleRun::query()->withoutGlobalScope('tenant')->count());
        Mail::assertNotQueued(ScheduledReportMail::class);

        // Re-enabling the feature on the plan allows scheduling again.
        $plan->update(['features' => null]);
        $schedule->unsetRelation('tenant')->load('tenant');

        $run = $service->sendScheduled($schedule->fresh(), Carbon::now($tenant->timezone));

        $this->assertNotNull($run);
        $this->assertSame('queued', $run->status);
        $this->assertSame(1, ReportScheduleRun::query()->withoutGlobalScope('tenant')->count());
        Mail::assertQueued(ScheduledReportMail::class, 1);
        $this->assertSame($owner->email, collect($run->recipients)->first());
    }
}
