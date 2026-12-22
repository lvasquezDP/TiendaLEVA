<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Requests\Tenant\SupplierRequest;
use App\Models\Supplier;
use App\Services\Billing\PlanAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SupplierController extends TenantController
{
    public function index(): Response
    {
        $suppliers = $this->tenant()
            ->suppliers()
            ->withCount('purchases')
            ->orderBy('name')
            ->get()
            ->map(fn (Supplier $supplier): array => [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'document' => $supplier->document,
                'contact_name' => $supplier->contact_name,
                'email' => $supplier->email,
                'phone' => $supplier->phone,
                'address' => $supplier->address,
                'notes' => $supplier->notes,
                'is_active' => $supplier->is_active,
                'purchases_count' => $supplier->purchases_count,
            ]);

        return Inertia::render('tenant/suppliers/index', [
            'suppliers' => $suppliers,
        ]);
    }

    public function store(SupplierRequest $request, PlanAccess $planAccess): RedirectResponse
    {
        $tenant = $this->tenant();

        DB::transaction(function () use ($tenant, $request, $planAccess): void {
            $planAccess->ensureWithinLimit($tenant, 'max_suppliers', $tenant->suppliers()->count());
            $tenant->suppliers()->create($request->validated());
        });

        return to_route('tenant.suppliers.index')->with('success', 'Proveedor creado.');
    }

    public function update(SupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($request->validated());

        return to_route('tenant.suppliers.index')->with('success', 'Proveedor actualizado.');
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        if ($supplier->purchases()->exists()) {
            return back()->with('error', 'No se puede eliminar un proveedor con compras registradas.');
        }

        $supplier->delete();

        return to_route('tenant.suppliers.index')->with('success', 'Proveedor eliminado.');
    }
}
