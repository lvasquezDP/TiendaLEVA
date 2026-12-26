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
                'name' => 'Paquete 1',
                'price' => 0,
                'currency' => 'MXN',
                'interval' => 'monthly',
                'description' => 'Paquete para tiendas pequeñas de una sola tienda: sin sucursales ni almacenes múltiples.',
                'is_active' => true,
                'max_employees' => 1,
                'max_pos_devices' => 1,
                'max_warehouses' => 1,
                'max_branches' => 1,
                'max_products' => 5000,
                'max_suppliers' => null,
                'features' => ['supplier_documents', 'support_chat'],
            ],
        );

        Plan::query()->updateOrCreate(
            ['slug' => 'paquete-2'],
            [
                'name' => 'Paquete 2',
                'price' => 0,
                'currency' => 'MXN',
                'interval' => 'monthly',
                'description' => 'Paquete multi-tienda: varias sucursales, almacenes y terminales. Precio pendiente de definir en /admin/plans.',
                'is_active' => true,
                'max_employees' => 4,
                'max_pos_devices' => 3,
                'max_warehouses' => 2,
                'max_branches' => 2,
                'max_products' => null,
                'max_suppliers' => null,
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
