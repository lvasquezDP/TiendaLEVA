<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        foreach (DB::table('tenants')->orderBy('id')->get(['id']) as $tenant) {
            $branch = DB::table('branches')
                ->where('tenant_id', $tenant->id)
                ->orderBy('id')
                ->first();

            if ($branch === null) {
                $branchId = DB::table('branches')->insertGetId([
                    'tenant_id' => $tenant->id,
                    'name' => 'Sucursal principal',
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $branchId = $branch->id;
            }

            if (! DB::table('warehouses')->where('tenant_id', $tenant->id)->exists()) {
                DB::table('warehouses')->insert([
                    'tenant_id' => $tenant->id,
                    'branch_id' => $branchId,
                    'name' => 'Almacén principal',
                    'is_default' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Los defaults se eliminan junto con sus tablas.
    }
};
