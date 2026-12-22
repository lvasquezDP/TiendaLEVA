<?php

namespace App\Services\Billing;

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class SubscriptionManager
{
    public function startTrial(Tenant $tenant, ?Plan $plan = null): Subscription
    {
        return DB::transaction(function () use ($tenant, $plan): Subscription {
            $plan ??= $this->defaultPlan();
            $endsAt = $tenant->trial_ends_at ?? now()->addDays((int) config('billing.trial_days', 14));

            $tenant->forceFill([
                'status' => 'active',
                'trial_ends_at' => $endsAt,
            ])->save();

            return $tenant->subscription()->updateOrCreate([], [
                'plan_id' => $plan?->id,
                'status' => SubscriptionStatus::Trialing,
                'current_period_start' => now(),
                'current_period_end' => $endsAt,
                'trial_reminder_sent_at' => null,
            ]);
        });
    }

    public function extendTrial(Tenant $tenant, int $days, ?Plan $plan = null): Subscription
    {
        return DB::transaction(function () use ($tenant, $days, $plan): Subscription {
            $current = $tenant->subscription;
            $base = $tenant->trial_ends_at?->isFuture() ? $tenant->trial_ends_at : now();
            $endsAt = $base->copy()->addDays($days);

            $tenant->forceFill([
                'status' => 'active',
                'trial_ends_at' => $endsAt,
            ])->save();

            return $tenant->subscription()->updateOrCreate([], [
                'plan_id' => $plan?->id ?? $current?->plan_id ?? $this->defaultPlan()?->id,
                'status' => SubscriptionStatus::Trialing,
                'current_period_start' => now(),
                'current_period_end' => $endsAt,
                'trial_reminder_sent_at' => null,
            ]);
        });
    }

    public function activate(Tenant $tenant, Plan $plan): Subscription
    {
        return DB::transaction(function () use ($tenant, $plan): Subscription {
            $tenant->forceFill([
                'status' => 'active',
                'trial_ends_at' => null,
            ])->save();

            return $tenant->subscription()->updateOrCreate([], [
                'plan_id' => $plan->id,
                'status' => SubscriptionStatus::Active,
                'current_period_start' => now(),
                'current_period_end' => now()->addMonthNoOverflow(),
            ]);
        });
    }

    public function suspend(Tenant $tenant): Subscription
    {
        return DB::transaction(function () use ($tenant): Subscription {
            $current = $tenant->subscription;

            $tenant->forceFill(['status' => 'suspended'])->save();

            return $tenant->subscription()->updateOrCreate([], [
                'plan_id' => $current?->plan_id ?? $this->defaultPlan()?->id,
                'status' => SubscriptionStatus::Suspended,
                'current_period_start' => $current?->current_period_start ?? now(),
                'current_period_end' => $current?->current_period_end ?? now(),
            ]);
        });
    }

    public function attachProviderDetails(
        Tenant $tenant,
        string $provider,
        ?string $customerId,
        ?string $subscriptionId,
        ?Plan $plan = null,
    ): Subscription {
        return DB::transaction(function () use ($tenant, $provider, $customerId, $subscriptionId, $plan): Subscription {
            $current = Subscription::query()->where('tenant_id', $tenant->id)->first();
            $planId = $plan?->id ?? $current?->plan_id ?? $this->defaultPlan()?->id;

            $data = [
                'plan_id' => $planId,
                'billing_provider' => $provider,
                'provider_customer_id' => $customerId ?? $current?->provider_customer_id,
                'provider_subscription_id' => $subscriptionId ?? $current?->provider_subscription_id,
            ];

            if ($current === null) {
                $data['status'] = SubscriptionStatus::Trialing;
                $data['current_period_start'] = now();
                $data['current_period_end'] = $tenant->trial_ends_at ?? now()->addDays((int) config('billing.trial_days', 14));
            }

            return Subscription::query()
                ->updateOrCreate(['tenant_id' => $tenant->id], $data)
                ->fresh();
        });
    }

    public function activateFromProvider(
        Tenant $tenant,
        Plan $plan,
        string $provider,
        ?string $customerId,
        ?string $subscriptionId,
        Carbon $periodStart,
        Carbon $periodEnd,
        ?string $providerStatus = 'active',
    ): Subscription {
        $previousStatus = $tenant->subscription?->status;

        $subscription = DB::transaction(function () use ($tenant, $plan, $provider, $customerId, $subscriptionId, $periodStart, $periodEnd, $providerStatus): Subscription {
            $current = Subscription::query()->where('tenant_id', $tenant->id)->first();

            $tenant->forceFill([
                'status' => 'active',
                'trial_ends_at' => null,
            ])->save();

            return Subscription::query()->updateOrCreate(['tenant_id' => $tenant->id], [
                'plan_id' => $plan->id,
                'status' => SubscriptionStatus::Active,
                'billing_provider' => $provider,
                'provider_customer_id' => $customerId ?? $current?->provider_customer_id,
                'provider_subscription_id' => $subscriptionId ?? $current?->provider_subscription_id,
                'provider_status' => $providerStatus,
                'cancel_at_period_end' => false,
                'grace_ends_at' => null,
                'last_payment_at' => now(),
                'last_payment_failed_at' => null,
                'canceled_at' => null,
                'current_period_start' => $periodStart,
                'current_period_end' => $periodEnd,
            ])->fresh();
        });

        if ($previousStatus !== SubscriptionStatus::Active) {
            app(BillingNotifier::class)->activated($tenant->fresh(), $subscription);
        }

        return $subscription;
    }

    public function renewFromProvider(
        Subscription $subscription,
        Carbon $periodStart,
        Carbon $periodEnd,
        ?string $providerStatus = 'active',
    ): Subscription {
        $previousStatus = $subscription->status;

        $updated = DB::transaction(function () use ($subscription, $periodStart, $periodEnd, $providerStatus): Subscription {
            $current = Subscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            $tenant = Tenant::query()->find($current->tenant_id);

            if ($tenant !== null) {
                $tenant->forceFill([
                    'status' => 'active',
                    'trial_ends_at' => null,
                ])->save();
            }

            $current->update([
                'status' => SubscriptionStatus::Active,
                'provider_status' => $providerStatus,
                'cancel_at_period_end' => false,
                'grace_ends_at' => null,
                'last_payment_at' => now(),
                'last_payment_failed_at' => null,
                'canceled_at' => null,
                'current_period_start' => $periodStart,
                'current_period_end' => $periodEnd,
            ]);

            return $current->fresh();
        });

        $tenant = $updated->tenant;

        if ($tenant !== null) {
            if ($previousStatus !== SubscriptionStatus::Active) {
                app(BillingNotifier::class)->activated($tenant, $updated);
            } else {
                app(BillingNotifier::class)->paymentReceived($tenant, $updated);
            }
        }

        return $updated;
    }

    public function markPastDue(
        Subscription $subscription,
        ?string $providerStatus = null,
        ?Carbon $graceEndsAt = null,
    ): Subscription {
        $previousStatus = $subscription->status;

        $updated = DB::transaction(function () use ($subscription, $providerStatus, $graceEndsAt): Subscription {
            $current = Subscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();

            if ($current->status === SubscriptionStatus::Canceled) {
                return $current;
            }

            $current->update([
                'status' => SubscriptionStatus::PastDue,
                'provider_status' => $providerStatus ?? $current->provider_status,
                'grace_ends_at' => $current->grace_ends_at ?? $graceEndsAt ?? now()->addDays($this->graceDays()),
                'last_payment_failed_at' => now(),
            ]);

            return $current->fresh(['tenant', 'plan']);
        });

        if ($previousStatus !== SubscriptionStatus::PastDue && $updated->tenant !== null) {
            app(BillingNotifier::class)->paymentFailed($updated->tenant, $updated);
        }

        return $updated;
    }

    public function markCancelAtPeriodEnd(Subscription $subscription, bool $value = true, ?string $providerStatus = null): Subscription
    {
        $current = Subscription::query()->whereKey($subscription->id)->firstOrFail();
        $updates = ['cancel_at_period_end' => $value];

        if ($providerStatus !== null) {
            $updates['provider_status'] = $providerStatus;
        }

        $current->update($updates);

        return $current->fresh();
    }

    public function markCanceled(Subscription $subscription, ?string $providerStatus = 'canceled'): Subscription
    {
        $shouldNotify = false;

        $updated = DB::transaction(function () use ($subscription, $providerStatus, &$shouldNotify): Subscription {
            $current = Subscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            $alreadyCanceled = $current->status === SubscriptionStatus::Canceled;

            $current->update([
                'status' => SubscriptionStatus::Canceled,
                'provider_status' => $providerStatus ?? $current->provider_status,
                'cancel_at_period_end' => false,
                'grace_ends_at' => null,
                'canceled_at' => $current->canceled_at ?? now(),
            ]);

            $tenant = Tenant::query()->find($current->tenant_id);

            if ($tenant !== null) {
                $tenant->forceFill(['status' => 'suspended'])->save();
            }

            $shouldNotify = ! $alreadyCanceled;

            return $current->fresh(['tenant', 'plan']);
        });

        if ($shouldNotify && $updated->tenant !== null) {
            app(BillingNotifier::class)->canceled($updated->tenant, $updated);
        }

        return $updated;
    }

    /**
     * @return array{trial_past_due: int, suspended: int, canceled: int}
     */
    public function processScheduledBilling(?Carbon $now = null): array
    {
        $now ??= now();
        $result = ['trial_past_due' => 0, 'suspended' => 0, 'canceled' => 0];
        $graceDays = $this->graceDays();

        $trialExpired = Subscription::query()
            ->where('status', SubscriptionStatus::Trialing->value)
            ->whereNotNull('current_period_end')
            ->where('current_period_end', '<=', $now)
            ->get();

        foreach ($trialExpired as $subscription) {
            $this->markPastDue(
                $subscription,
                'trial_expired',
                $subscription->current_period_end?->copy()->addDays($graceDays) ?? $now->copy()->addDays($graceDays),
            );
            $result['trial_past_due']++;
        }

        $cancelDue = Subscription::query()
            ->where('cancel_at_period_end', true)
            ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::PastDue->value])
            ->whereNotNull('current_period_end')
            ->where('current_period_end', '<=', $now)
            ->get();

        foreach ($cancelDue as $subscription) {
            $this->markCanceled($subscription, 'canceled');
            $result['canceled']++;
        }

        $pastDueExpired = Subscription::query()
            ->where('status', SubscriptionStatus::PastDue->value)
            ->whereNotNull('grace_ends_at')
            ->where('grace_ends_at', '<=', $now)
            ->get();

        foreach ($pastDueExpired as $subscription) {
            $suspended = DB::transaction(function () use ($subscription): bool {
                $current = Subscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();

                if ($current->status !== SubscriptionStatus::PastDue) {
                    return false;
                }

                $current->update(['status' => SubscriptionStatus::Suspended]);
                $tenant = Tenant::query()->find($current->tenant_id);

                if ($tenant !== null) {
                    $tenant->forceFill(['status' => 'suspended'])->save();
                }

                return $tenant !== null;
            });

            if ($suspended) {
                $tenant = Tenant::query()->find($subscription->tenant_id);

                if ($tenant !== null) {
                    app(BillingNotifier::class)->suspended($tenant);
                }

                $result['suspended']++;
            }
        }

        return $result;
    }

    private function graceDays(): int
    {
        return max(0, (int) config('billing.grace_days', 5));
    }

    private function defaultPlan(): ?Plan
    {
        return Plan::query()
            ->where('slug', (string) config('billing.default_plan_slug', 'basico'))
            ->where('is_active', true)
            ->first()
            ?? Plan::query()->where('is_active', true)->orderBy('price')->first();
    }
}
