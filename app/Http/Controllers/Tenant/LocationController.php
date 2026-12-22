<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Requests\Tenant\BranchRequest;
use App\Http\Requests\Tenant\WarehouseRequest;
use App\Models\Branch;
use App\Models\Warehouse;
use App\Services\Billing\PlanAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class LocationController extends TenantController
{
    public function index(): Response
    {
        $tenant = $this->tenant();

        $branches = $tenant->branches()
            ->withCount('warehouses')
            ->orderBy('name')
            ->get()
            ->map(fn (Branch $branch): array => [
                'id' => $branch->id,
                'name' => $branch->name,
                'address' => $branch->address,
                'phone' => $branch->phone,
                'is_active' => $branch->is_active,
                'warehouses_count' => $branch->warehouses_count,
            ]);

        $warehouses = $tenant->warehouses()
            ->with('branch:id,name')
            ->orderBy('name')
            ->get()
            ->map(fn (Warehouse $warehouse): array => [
                'id' => $warehouse->id,
                'name' => $warehouse->name,
                'code' => $warehouse->code,
                'is_default' => $warehouse->is_default,
                'branch' => $warehouse->branch?->only(['id', 'name']),
            ]);

        return Inertia::render('tenant/locations/index', [
            'branches' => $branches,
            'warehouses' => $warehouses,
        ]);
    }

    public function storeBranch(BranchRequest $request, PlanAccess $planAccess): RedirectResponse
    {
        $tenant = $this->tenant();
        $validated = $request->validated();

        DB::transaction(function () use ($tenant, $validated, $planAccess): void {
            $planAccess->ensureWithinLimit($tenant, 'max_branches', $tenant->branches()->count());
            $tenant->branches()->create($validated);
        });

        return to_route('tenant.locations.index')->with('success', 'Sucursal creada.');
    }

    public function updateBranch(BranchRequest $request, Branch $branch): RedirectResponse
    {
        $branch->update($request->validated());

        return to_route('tenant.locations.index')->with('success', 'Sucursal actualizada.');
    }

    public function storeWarehouse(WarehouseRequest $request, PlanAccess $planAccess): RedirectResponse
    {
        $validated = $request->validated();
        $tenant = $this->tenant();

        DB::transaction(function () use ($tenant, $validated, $planAccess): void {
            $planAccess->ensureWithinLimit($tenant, 'max_warehouses', $tenant->warehouses()->count());

            if ((bool) ($validated['is_default'] ?? false)) {
                $tenant->warehouses()->update(['is_default' => false]);
            }

            $tenant->warehouses()->create([
                'branch_id' => $validated['branch_id'],
                'name' => $validated['name'],
                'code' => $validated['code'] ?? null,
                'is_default' => (bool) ($validated['is_default'] ?? false),
            ]);
        });

        return to_route('tenant.locations.index')->with('success', 'Almacén creado.');
    }

    public function updateWarehouse(WarehouseRequest $request, Warehouse $warehouse): RedirectResponse
    {
        $validated = $request->validated();
        $tenant = $this->tenant();

        DB::transaction(function () use ($tenant, $warehouse, $validated): void {
            if ((bool) ($validated['is_default'] ?? false)) {
                $tenant->warehouses()
                    ->whereKeyNot($warehouse->id)
                    ->update(['is_default' => false]);
            }

            $warehouse->update([
                'branch_id' => $validated['branch_id'],
                'name' => $validated['name'],
                'code' => $validated['code'] ?? null,
                'is_default' => (bool) ($validated['is_default'] ?? false),
            ]);
        });

        return to_route('tenant.locations.index')->with('success', 'Almacén actualizado.');
    }
}
