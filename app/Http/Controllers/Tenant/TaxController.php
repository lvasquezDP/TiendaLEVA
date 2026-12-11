<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Requests\Tenant\TaxRequest;
use App\Models\Tax;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class TaxController extends TenantController
{
    public function index(): Response
    {
        $taxes = $this->tenant()
            ->taxes()
            ->withCount('products')
            ->orderBy('name')
            ->get()
            ->map(fn (Tax $tax): array => [
                'id' => $tax->id,
                'name' => $tax->name,
                'rate' => $tax->rate,
                'is_included' => $tax->is_included,
                'is_active' => $tax->is_active,
                'products_count' => $tax->products_count,
            ]);

        return Inertia::render('tenant/taxes/index', [
            'taxes' => $taxes,
        ]);
    }

    public function store(TaxRequest $request): RedirectResponse
    {
        $this->tenant()->taxes()->create($request->validated());

        return to_route('tenant.taxes.index')->with('success', 'Impuesto creado.');
    }

    public function update(TaxRequest $request, Tax $tax): RedirectResponse
    {
        $tax->update($request->validated());

        return to_route('tenant.taxes.index')->with('success', 'Impuesto actualizado.');
    }

    public function destroy(Tax $tax): RedirectResponse
    {
        $tax->delete();

        return to_route('tenant.taxes.index')->with('success', 'Impuesto eliminado.');
    }
}
