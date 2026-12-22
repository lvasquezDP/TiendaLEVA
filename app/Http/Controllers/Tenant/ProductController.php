<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Requests\Tenant\ProductRequest;
use App\Models\Product;
use App\Models\Stock;
use App\Models\Tenant;
use App\Services\Billing\PlanAccess;
use App\Services\Inventory\StockManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends TenantController
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->toString();

        $products = Product::query()
            ->with(['category:id,name', 'tax:id,name,rate'])
            ->withSum('stocks as stock_quantity', 'quantity')
            ->search($search)
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Product $product): array => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'category' => $product->category?->name,
                'tax' => $product->tax === null ? null : [
                    'name' => $product->tax->name,
                    'rate' => $product->tax->rate,
                ],
                'price' => $product->price,
                'cost' => $product->cost,
                'unit' => $product->unit,
                'track_stock' => $product->track_stock,
                'is_active' => $product->is_active,
                'stock_quantity' => (float) ($product->stock_quantity ?? 0),
            ]);

        return Inertia::render('tenant/products/index', [
            'products' => $products,
            'filters' => ['search' => $search],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('tenant/products/create', $this->formOptions($this->tenant()));
    }

    public function store(ProductRequest $request, StockManager $stockManager, PlanAccess $planAccess): RedirectResponse
    {
        $validated = $request->validated();
        $tenant = $this->tenant();

        DB::transaction(function () use ($validated, $tenant, $request, $stockManager, $planAccess): void {
            $planAccess->ensureWithinLimit($tenant, 'max_products', $tenant->products()->count());

            $product = $tenant->products()->create([
                'category_id' => $validated['category_id'] ?? null,
                'tax_id' => $validated['tax_id'] ?? null,
                'name' => $validated['name'],
                'sku' => $validated['sku'],
                'barcode' => $validated['barcode'] ?? null,
                'description' => $validated['description'] ?? null,
                'unit' => $validated['unit'],
                'price' => $validated['price'],
                'cost' => $validated['cost'] ?? 0,
                'track_stock' => (bool) ($validated['track_stock'] ?? true),
                'is_active' => (bool) ($validated['is_active'] ?? true),
            ]);

            if (! $product->track_stock) {
                return;
            }

            $warehouse = $tenant->warehouses()->find($validated['warehouse_id'] ?? null)
                ?? $tenant->warehouses()->where('is_default', true)->first()
                ?? $tenant->warehouses()->first();

            if ($warehouse === null) {
                return;
            }

            $stockManager->recordInitial(
                $product,
                $warehouse,
                (float) ($validated['initial_stock'] ?? 0),
                (float) ($validated['cost'] ?? 0),
                $request->user(),
                (float) ($validated['min_stock'] ?? 0),
            );
        });

        return to_route('tenant.products.index')->with('success', 'Producto creado.');
    }

    public function edit(Product $product): Response
    {
        $tenant = $this->tenant();
        $product->loadMissing(['stocks.warehouse:id,name']);

        return Inertia::render('tenant/products/edit', array_merge($this->formOptions($tenant), [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'category_id' => $product->category_id,
                'tax_id' => $product->tax_id,
                'description' => $product->description,
                'unit' => $product->unit,
                'price' => $product->price,
                'cost' => $product->cost,
                'track_stock' => $product->track_stock,
                'is_active' => $product->is_active,
            ],
            'stocks' => $product->stocks
                ->map(fn (Stock $stock): array => [
                    'id' => $stock->id,
                    'warehouse' => $stock->warehouse?->name,
                    'quantity' => (float) $stock->quantity,
                    'min_quantity' => (float) $stock->min_quantity,
                ])
                ->values(),
        ]));
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $validated = $request->validated();

        $product->update([
            'category_id' => $validated['category_id'] ?? null,
            'tax_id' => $validated['tax_id'] ?? null,
            'name' => $validated['name'],
            'sku' => $validated['sku'],
            'barcode' => $validated['barcode'] ?? null,
            'description' => $validated['description'] ?? null,
            'unit' => $validated['unit'],
            'price' => $validated['price'],
            'cost' => $validated['cost'] ?? 0,
            'track_stock' => (bool) ($validated['track_stock'] ?? true),
            'is_active' => (bool) ($validated['is_active'] ?? true),
        ]);

        return to_route('tenant.products.index')->with('success', 'Producto actualizado.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        // Los movimientos de stock son el historial del inventario: borrar el
        // producto en cascada lo destruiría. En ese caso se desactiva.
        if ($product->stockMovements()->exists()) {
            return to_route('tenant.products.index')
                ->with('error', 'Este producto tiene movimientos de inventario. Desactívalo en lugar de eliminarlo.');
        }

        $product->delete();

        return to_route('tenant.products.index')->with('success', 'Producto eliminado.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(Tenant $tenant): array
    {
        return [
            'categories' => $tenant->categories()->orderBy('name')->get(['id', 'name']),
            'taxes' => $tenant->taxes()->orderBy('name')->get(['id', 'name', 'rate', 'is_included']),
            'warehouses' => $tenant->warehouses()->orderBy('name')->get(['id', 'name', 'is_default']),
            'defaultWarehouseId' => $tenant->warehouses()->where('is_default', true)->value('id')
                ?? $tenant->warehouses()->orderBy('name')->value('id'),
            'units' => config('catalog.units', []),
        ];
    }
}
