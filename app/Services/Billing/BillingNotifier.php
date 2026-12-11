<?php

namespace App\Services\Billing;

use App\Mail\SubscriptionActivatedMail;
use App\Mail\TenantSuspendedMail;
use App\Mail\TenantWelcomeMail;
use App\Mail\TrialEndingSoonMail;
use App\Mail\TrialExtendedMail;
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

    /**
     * @return Collection<int, User>
     */
    private function owners(Tenant $tenant): Collection
    {
        return $tenant->memberships()
            ->where('role', 'owner')
            ->with('user')
            ->get()
            ->pluck('user')
            ->filter()
            ->values();
    }
}
