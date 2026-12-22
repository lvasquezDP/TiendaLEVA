<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\SubscriptionManager;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $password = Hash::make('password');

        $plan = Plan::query()->updateOrCreate(
            ['slug' => 'basico'],
            [
                'name' => 'Plan Básico',
                'price' => 0,
                'currency' => 'MXN',
                'interval' => 'monthly',
                'description' => 'Plan inicial. Edita el precio, límites y funciones desde /admin/plans.',
                'is_active' => true,
                'features' => array_keys(Plan::FEATURES),
            ],
        );

        User::query()->updateOrCreate(
            ['email' => 'admin@tiendaleva.test'],
            [
                'name' => 'Platform Admin',
                'password' => $password,
                'email_verified_at' => now(),
                'is_platform_admin' => true,
            ],
        );

        $owner = User::query()->updateOrCreate(
            ['email' => 'dueno@tiendaleva.test'],
            [
                'name' => 'Dueño Tienda Demo',
                'password' => $password,
                'email_verified_at' => now(),
                'is_platform_admin' => false,
            ],
        );

        $tenant = Tenant::query()->updateOrCreate(
            ['slug' => 'demo'],
            [
                'name' => 'Tienda Demo',
                'domain' => 'demo.localhost',
                'status' => 'active',
                'timezone' => 'America/Mexico_City',
                'currency' => 'MXN',
                'trial_ends_at' => now()->addDays(14),
            ],
        );

        $tenant->memberships()->updateOrCreate(
            ['user_id' => $owner->id],
            ['role' => 'owner'],
        );

        if (! $tenant->subscription()->exists()) {
            app(SubscriptionManager::class)->startTrial($tenant, $plan);
        }

        app(TenantProvisioner::class)->provision($tenant);
    }
}
