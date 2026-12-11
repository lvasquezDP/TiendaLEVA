<?php

namespace Tests\Feature\Billing;

use App\Mail\TrialEndingSoonMail;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\SubscriptionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TrialReminderTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_sends_a_trial_reminder_once(): void
    {
        Mail::fake();

        $plan = Plan::factory()->create(['slug' => 'basico', 'is_active' => true]);
        $tenant = Tenant::factory()->create(['trial_ends_at' => now()->addDays(2)]);
        $subscription = app(SubscriptionManager::class)->startTrial($tenant, $plan);

        $owner = User::factory()->create();
        $tenant->memberships()->create([
            'user_id' => $owner->id,
            'role' => 'owner',
        ]);

        $this->artisan('tenants:send-trial-reminders')->assertSuccessful();

        Mail::assertQueued(TrialEndingSoonMail::class, 1);
        $this->assertNotNull($subscription->fresh()->trial_reminder_sent_at);

        $this->artisan('tenants:send-trial-reminders')->assertSuccessful();

        Mail::assertQueued(TrialEndingSoonMail::class, 1);
    }
}
