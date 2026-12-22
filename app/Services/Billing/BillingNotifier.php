<?php

namespace App\Services\Billing;

use App\Mail\PaymentFailedMail;
use App\Mail\PaymentReceivedMail;
use App\Mail\SubscriptionActivatedMail;
use App\Mail\SubscriptionCanceledMail;
use App\Mail\TenantSuspendedMail;
use App\Mail\TenantWelcomeMail;
use App\Mail\TrialEndingSoonMail;
use App\Mail\TrialExtendedMail;
use App\Models\Membership;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

class BillingNotifier
{
    public function welcome(User $user, Tenant $tenant, int $trialDays): void
    {
        Mail::to($user)->queue(new TenantWelcomeMail($tenant, $user, $trialDays));
    }

    public function trialExtended(Tenant $tenant, int $days): void
    {
        $this->owners($tenant)->each(
            fn (User $user) => Mail::to($user)->queue(new TrialExtendedMail($tenant, $user, $days))
        );
    }

    public function activated(Tenant $tenant, Subscription $subscription): void
    {
        $subscription->loadMissing('plan');

        $this->owners($tenant)->each(
            fn (User $user) => Mail::to($user)->queue(new SubscriptionActivatedMail($tenant, $user, $subscription))
        );
    }

    public function suspended(Tenant $tenant): void
    {
        $this->owners($tenant)->each(
            fn (User $user) => Mail::to($user)->queue(new TenantSuspendedMail($tenant, $user))
        );
    }

    public function trialEndingSoon(Tenant $tenant, int $daysLeft): void
    {
        $this->owners($tenant)->each(
            fn (User $user) => Mail::to($user)->queue(new TrialEndingSoonMail($tenant, $user, $daysLeft))
        );
    }

    public function paymentFailed(Tenant $tenant, Subscription $subscription): void
    {
        $graceDays = max(0, (int) config('billing.grace_days', 5));

        $this->owners($tenant)->each(
            fn (User $user) => Mail::to($user)->queue(new PaymentFailedMail($tenant, $user, $graceDays))
        );
    }

    public function paymentReceived(Tenant $tenant, Subscription $subscription): void
    {
        $subscription->loadMissing('plan');

        $this->owners($tenant)->each(
            fn (User $user) => Mail::to($user)->queue(new PaymentReceivedMail($tenant, $user, $subscription))
        );
    }

    public function canceled(Tenant $tenant, Subscription $subscription): void
    {
        $this->owners($tenant)->each(
            fn (User $user) => Mail::to($user)->queue(new SubscriptionCanceledMail($tenant, $user))
        );
    }

    /**
     * @return Collection<int, User>
     */
    private function owners(Tenant $tenant): Collection
    {
        return Membership::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenant->id)
            ->where('role', 'owner')
            ->with('user')
            ->get()
            ->pluck('user')
            ->filter()
            ->values();
    }
}
