<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Tenancy\TenantContext;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceController extends Controller
{
    public function dashboard(): Response
    {
        $tenant = $this->tenant();
        $tenant->loadMissing('subscription.plan');

        $branches = $tenant->branches()
            ->withCount('warehouses')
            ->orderBy('name')
            ->get()
            ->map(fn (Branch $branch): array => [
                'id' => $branch->id,
                'name' => $branch->name,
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

        return Inertia::render('tenant/dashboard', [
            'branches' => $branches,
            'warehouses' => $warehouses,
            'subscription' => $tenant->subscription === null ? null : [
                'status' => $tenant->subscription->status->value,
                'status_label' => $tenant->subscription->status->label(),
                'plan' => $tenant->subscription->plan?->name,
                'current_period_end' => $tenant->subscription->current_period_end?->toIso8601String(),
            ],
        ]);
    }

    public function products(): Response
    {
        return $this->module('Productos', 'Catálogo, precios, impuestos y códigos de barras.');
    }

    public function inventory(): Response
    {
        return $this->module('Inventario', 'Stock por almacén, movimientos, ajustes y transferencias.');
    }

    public function suppliers(): Response
    {
        return $this->module('Proveedores', 'Directorio de proveedores y compras.');
    }

    public function purchases(): Response
    {
        return $this->module('Compras', 'Órdenes de compra y recepción de mercancía.');
    }

    private function module(string $title, string $description): Response
    {
        return Inertia::render('tenant/module', [
            'title' => $title,
            'description' => $description,
        ]);
    }

    private function tenant(): Tenant
    {
        $tenant = app(TenantContext::class)->get();

        abort_if($tenant === null, 404);

        return $tenant;
    }
}
