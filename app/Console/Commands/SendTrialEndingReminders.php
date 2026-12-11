<?php

namespace App\Console\Commands;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Services\Billing\BillingNotifier;
use Illuminate\Console\Command;

class SendTrialEndingReminders extends Command
{
    protected $signature = 'tenants:send-trial-reminders {--days=3}';

    protected $description = 'Envía recordatorios a las tiendas cuya prueba está por terminar';

    public function handle(BillingNotifier $notifier): int
    {
        $days = max(1, (int) $this->option('days'));

        $subscriptions = Subscription::query()
            ->where('status', SubscriptionStatus::Trialing)
            ->whereNull('trial_reminder_sent_at')
            ->whereNotNull('current_period_end')
            ->whereBetween('current_period_end', [now(), now()->addDays($days)])
            ->with('tenant')
            ->get();

        foreach ($subscriptions as $subscription) {
            if ($subscription->tenant === null) {
                continue;
            }

            if (! $subscription->tenant->memberships()->where('role', 'owner')->exists()) {
                continue;
            }

            $daysLeft = max(0, (int) ceil(now()->diffInDays($subscription->current_period_end, false)));

            $notifier->trialEndingSoon($subscription->tenant, $daysLeft);

            $subscription->forceFill(['trial_reminder_sent_at' => now()])->save();
        }

        $this->info('Recordatorios enviados: '.$subscriptions->count());

        return self::SUCCESS;
    }
}
