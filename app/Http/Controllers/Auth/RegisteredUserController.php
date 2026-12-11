<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\SubscriptionManager;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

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
    public function store(RegisterRequest $request, SubscriptionManager $subscriptions): RedirectResponse
    {
        $validated = $request->validated();

        $user = DB::transaction(function () use ($validated, $subscriptions): User {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
            ]);

            $tenant = Tenant::create([
                'name' => $validated['store_name'],
                'slug' => $validated['store_slug'],
                'status' => 'active',
                'timezone' => (string) config('app.timezone', 'UTC'),
                'currency' => 'USD',
            ]);

            $subscriptions->startTrial($tenant);

            $tenant->memberships()->create([
                'user_id' => $user->id,
                'role' => 'owner',
            ]);

            return $user;
        });

        event(new Registered($user));

        Auth::login($user);

        $trialDays = (int) config('billing.trial_days', 14);

        return to_route('dashboard')->with(
            'success',
            'Tu tienda "'.$validated['store_name'].'" está lista. Tienes '.$trialDays.' días de prueba.'
        );
    }
}
