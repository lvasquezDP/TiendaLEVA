<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Requests\Tenant\StockAdjustmentRequest;
use App\Http\Requests\Tenant\StockTransferRequest;
use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Services\Inventory\StockManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends TenantController
{
    public function index(Request $request): Response
    {
        $tenant = $this->tenant();
        $warehouseId = $request->integer('warehouse_id');
        $lowStock = $request->boolean('low_stock');

        $stocks = Stock::query()
            ->with([
                'product:id,name,sku,unit',
                'warehouse:id,name,branch_id',
                'warehouse.branch:id,name',
            ])
            ->when($warehouseId > 0, fn (Builder $query): Builder => $query->where('warehouse_id', $warehouseId))
            ->when($lowStock, fn (Builder $query): Builder => $query->lowStock())
            ->orderBy('warehouse_id')
            ->orderBy('product_id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Stock $stock): array => [
                'id' => $stock->id,
                'product' => [
                    'id' => $stock->product->id,
                    'name' => $stock->product->name,
                    'sku' => $stock->product->sku,
                    'unit' => $stock->product->unit,
                ],
                'warehouse' => [
                    'id' => $stock->warehouse->id,
                    'name' => $stock->warehouse->name,
                    'branch' => $stock->warehouse->branch?->only(['id', 'name']),
                ],
                'quantity' => (float) $stock->quantity,
                'min_quantity' => (float) $stock->min_quantity,
                'is_low' => (float) $stock->min_quantity > 0
                    && (float) $stock->quantity <= (float) $stock->min_quantity,
            ]);

        return Inertia::render('tenant/inventory/index', [
            'stocks' => $stocks,
            'warehouses' => $this->warehouseOptions($tenant),
            'products' => $tenant->products()
                ->orderBy('name')
                ->get(['id', 'name', 'sku'])
                ->map(fn (Product $product): array => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                ]),
            'filters' => [
                'warehouse_id' => $warehouseId > 0 ? $warehouseId : null,
                'low_stock' => $lowStock,
            ],
            'lowStockCount' => Stock::query()->lowStock()->count(),
        ]);
    }

    public function movements(Request $request): Response
    {
        $tenant = $this->tenant();
        $warehouseId = $request->integer('warehouse_id');
        $type = (string) $request->query('type', '');

        if (! array_key_exists($type, StockMovement::typeLabels())) {
            $type = '';
        }

        $movements = StockMovement::query()
            ->with(['product:id,name,sku', 'warehouse:id,name', 'user:id,name'])
            ->when($warehouseId > 0, fn (Builder $query): Builder => $query->where('warehouse_id', $warehouseId))
            ->when($type !== '', fn (Builder $query): Builder => $query->where('type', $type))
            ->latest()
            ->paginate(30)
            ->withQueryString()
            ->through(fn (StockMovement $movement): array => [
                'id' => $movement->id,
                'product' => $movement->product?->only(['name', 'sku']),
                'warehouse' => $movement->warehouse?->only(['name']),
                'type' => $movement->type,
                'type_label' => StockMovement::typeLabel($movement->type),
                'quantity' => (float) $movement->quantity,
                'notes' => $movement->notes,
                'user' => $movement->user?->name,
                'created_at' => $movement->created_at?->toIso8601String(),
            ]);

        return Inertia::render('tenant/inventory/movements', [
            'movements' => $movements,
            'warehouses' => $this->warehouseOptions($tenant),
            'types' => StockMovement::typeLabels(),
            'filters' => [
                'warehouse_id' => $warehouseId > 0 ? $warehouseId : null,
                'type' => $type !== '' ? $type : null,
            ],
        ]);
    }

    public function adjust(StockAdjustmentRequest $request, StockManager $stockManager): RedirectResponse
    {
        $validated = $request->validated();
        $tenant = $this->tenant();

        $product = $tenant->products()->findOrFail($validated['product_id']);
        $warehouse = $tenant->warehouses()->findOrFail($validated['warehouse_id']);

        $movement = $stockManager->adjust(
            $product,
            $warehouse,
            (float) $validated['new_quantity'],
            $request->user(),
            $validated['notes'] ?? null,
        );

        return back()->with(
            'success',
            $movement === null ? 'No había diferencias de stock.' : 'Stock ajustado.',
        );
    }

    public function transfer(StockTransferRequest $request, StockManager $stockManager): RedirectResponse
    {
        $validated = $request->validated();
        $tenant = $this->tenant();

        $product = $tenant->products()->findOrFail($validated['product_id']);
        $from = $tenant->warehouses()->findOrFail($validated['from_warehouse_id']);
        $to = $tenant->warehouses()->findOrFail($validated['to_warehouse_id']);

        $stockManager->transfer(
            $product,
            $from,
            $to,
            (float) $validated['quantity'],
            $request->user(),
            $validated['notes'] ?? null,
        );

        return back()->with('success', 'Transferencia registrada.');
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function warehouseOptions(Tenant $tenant): Collection
    {
        return $tenant->warehouses()
            ->with('branch:id,name')
            ->orderBy('name')
            ->get()
            ->map(fn (Warehouse $warehouse): array => [
                'id' => $warehouse->id,
                'name' => $warehouse->name,
                'branch' => $warehouse->branch?->only(['id', 'name']),
            ]);
    }
}
