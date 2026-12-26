<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\BillingNotifier;
use App\Services\Billing\SubscriptionManager;
use App\Services\Tenancy\TenantProvisioner;
use App\Services\Tenancy\UserLanding;
use App\Support\TenantUrl;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class RegisteredUserController extends Controller
{
    /**
     * Show the registration page.
     */
    public function create(): Response
    {
        return Inertia::render('auth/register', [
            'centralDomain' => (string) config('tenancy.central_domain'),
        ]);
    }

    /**
     * Handle an incoming registration request.
     */
    public function store(RegisterRequest $request, SubscriptionManager $subscriptions, BillingNotifier $notifier, TenantProvisioner $provisioner, UserLanding $landing): SymfonyResponse
    {
        $validated = $request->validated();
        $trialDays = (int) config('billing.trial_days', 14);

        [$user, $tenant] = DB::transaction(function () use ($validated, $subscriptions, $provisioner): array {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
            ]);

            $tenant = Tenant::create([
                'name' => $validated['store_name'],
                'slug' => $validated['store_slug'],
                'status' => 'active',
                'timezone' => (string) config('tenancy.default_timezone', 'America/Mexico_City'),
                'currency' => (string) config('tenancy.default_currency', 'MXN'),
            ]);

            $subscriptions->startTrial($tenant);

            $tenant->memberships()->create([
                'user_id' => $user->id,
                'role' => 'owner',
            ]);

            $provisioner->provision($tenant);

            return [$user, $tenant];
        });

        event(new Registered($user));

        Auth::login($user);

        $notifier->welcome($user, $tenant, $trialDays);

        session()->flash('success', 'Tu tienda "'.$validated['store_name'].'" está lista. Completa la configuración inicial.');

        return $landing->redirectResponse($landing->loginUrlTo($user, $tenant, TenantUrl::app($tenant).'?onboarding=1'));
    }
}
