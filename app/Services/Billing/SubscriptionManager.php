<?php

namespace App\Services\Billing;

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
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

    private function defaultPlan(): ?Plan
    {
        return Plan::query()
            ->where('slug', (string) config('billing.default_plan_slug', 'basico'))
            ->where('is_active', true)
            ->first()
            ?? Plan::query()->where('is_active', true)->orderBy('price')->first();
    }
}
