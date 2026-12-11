<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Models\User;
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
                'timezone' => 'America/Bogota',
                'currency' => 'COP',
                'trial_ends_at' => now()->addDays(14),
            ],
        );

        $tenant->memberships()->updateOrCreate(
            ['user_id' => $owner->id],
            ['role' => 'owner'],
        );
    }
}
