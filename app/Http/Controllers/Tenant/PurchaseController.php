<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\PurchaseStatus;
use App\Http\Requests\Tenant\StorePurchaseRequest;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Services\Inventory\StockManager;
use App\Services\Purchasing\PurchaseManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseController extends TenantController
{
    public function index(Request $request): Response
    {
        $tenant = $this->tenant();
        $status = (string) $request->query('status', '');
        $supplierId = $request->integer('supplier_id');

        if (! array_key_exists($status, PurchaseStatus::options())) {
            $status = '';
        }

        $purchases = Purchase::query()
            ->with(['supplier:id,name', 'warehouse:id,name'])
            ->withCount('items')
            ->when($status !== '', fn (Builder $query): Builder => $query->where('status', $status))
            ->when($supplierId > 0, fn (Builder $query): Builder => $query->where('supplier_id', $supplierId))
            ->latest('purchased_at')
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Purchase $purchase): array => [
                'id' => $purchase->id,
                'document_number' => $purchase->document_number,
                'purchased_at' => $purchase->purchased_at?->toDateString(),
                'supplier' => $purchase->supplier?->name,
                'warehouse' => $purchase->warehouse?->name,
                'items_count' => $purchase->items_count,
                'subtotal' => $purchase->subtotal,
                'tax_total' => $purchase->tax_total,
                'total' => $purchase->total,
                'status' => $purchase->status->value,
                'status_label' => $purchase->status->label(),
            ]);

        return Inertia::render('tenant/purchases/index', [
            'purchases' => $purchases,
            'suppliers' => $this->supplierOptions($tenant),
            'statuses' => PurchaseStatus::options(),
            'filters' => [
                'status' => $status !== '' ? $status : null,
                'supplier_id' => $supplierId > 0 ? $supplierId : null,
            ],
        ]);
    }

    public function create(): Response
    {
        $tenant = $this->tenant();

        return Inertia::render('tenant/purchases/create', [
            'suppliers' => $this->supplierOptions($tenant),
            'warehouses' => $tenant->warehouses()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Warehouse $warehouse): array => [
                    'id' => $warehouse->id,
                    'name' => $warehouse->name,
                ]),
            'products' => $tenant->products()
                ->with('tax:id,rate,is_included')
                ->orderBy('name')
                ->get(['id', 'name', 'sku', 'cost', 'tax_id'])
                ->map(fn (Product $product): array => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'cost' => $product->cost,
                    'tax_rate' => $product->tax?->rate ?? '0',
                    'tax_included' => (bool) ($product->tax?->is_included ?? false),
                ]),
            'defaultWarehouseId' => $tenant->warehouses()->where('is_default', true)->value('id')
                ?? $tenant->warehouses()->orderBy('name')->value('id'),
            'today' => now()->toDateString(),
        ]);
    }

    public function store(StorePurchaseRequest $request, PurchaseManager $manager): RedirectResponse
    {
        $validated = $request->validated();
        $tenant = $this->tenant();

        $supplier = $tenant->suppliers()->findOrFail($validated['supplier_id']);
        $warehouse = $tenant->warehouses()->findOrFail($validated['warehouse_id']);

        $purchase = $manager->create(
            $tenant,
            $supplier,
            $warehouse,
            $request->user(),
            $validated,
            $validated['items'],
        );

        return to_route('tenant.purchases.show', $purchase)
            ->with('success', 'Compra creada en borrador.');
    }

    public function show(Purchase $purchase): Response
    {
        $purchase->load([
            'supplier:id,name',
            'warehouse:id,name',
            'user:id,name',
            'items.product:id,name,sku',
        ]);

        return Inertia::render('tenant/purchases/show', [
            'purchase' => [
                'id' => $purchase->id,
                'status' => $purchase->status->value,
                'status_label' => $purchase->status->label(),
                'document_number' => $purchase->document_number,
                'purchased_at' => $purchase->purchased_at?->toDateString(),
                'received_at' => $purchase->received_at?->toIso8601String(),
                'notes' => $purchase->notes,
                'subtotal' => $purchase->subtotal,
                'tax_total' => $purchase->tax_total,
                'total' => $purchase->total,
                'supplier' => $purchase->supplier?->only(['id', 'name']),
                'warehouse' => $purchase->warehouse?->only(['id', 'name']),
                'user' => $purchase->user?->only(['id', 'name']),
                'items' => $purchase->items->map(fn (PurchaseItem $item): array => [
                    'id' => $item->id,
                    'product_name' => $item->product_name,
                    'sku' => $item->sku,
                    'quantity' => (float) $item->quantity,
                    'unit_cost' => $item->unit_cost,
                    'tax_rate' => $item->tax_rate,
                    'tax_included' => $item->tax_included,
                    'line_subtotal' => $item->line_subtotal,
                    'line_tax' => $item->line_tax,
                    'line_total' => $item->line_total,
                ]),
            ],
        ]);
    }

    public function receive(
        Request $request,
        Purchase $purchase,
        PurchaseManager $manager,
        StockManager $stockManager,
    ): RedirectResponse {
        if ($purchase->status !== PurchaseStatus::Draft) {
            return back()->with('error', 'Solo se pueden recibir compras en borrador.');
        }

        $manager->receive($purchase, $stockManager, $request->user());

        return back()->with('success', 'Compra recibida y stock actualizado.');
    }

    public function cancel(Purchase $purchase, PurchaseManager $manager): RedirectResponse
    {
        if ($purchase->status !== PurchaseStatus::Draft) {
            return back()->with('error', 'Solo se pueden cancelar compras en borrador.');
        }

        $manager->cancel($purchase);

        return back()->with('success', 'Compra cancelada.');
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function supplierOptions(Tenant $tenant): Collection
    {
        return $tenant->suppliers()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($supplier): array => [
                'id' => $supplier->id,
                'name' => $supplier->name,
            ]);
    }
}
