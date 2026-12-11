<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

class TenantProvisioner
{
    public function provision(Tenant $tenant): void
    {
        DB::transaction(function () use ($tenant): void {
            $branch = $tenant->branches()->orderBy('id')->first();

            if ($branch === null) {
                $branch = $tenant->branches()->create([
                    'name' => 'Sucursal principal',
                    'is_active' => true,
                ]);
            }

            if (! $tenant->warehouses()->exists()) {
                $tenant->warehouses()->create([
                    'branch_id' => $branch->id,
                    'name' => 'Almacén principal',
                    'is_default' => true,
                ]);
            }
        });
    }
}
