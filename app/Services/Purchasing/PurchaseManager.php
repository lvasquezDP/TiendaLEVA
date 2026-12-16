<?php

namespace App\Services\Purchasing;

use App\Enums\PurchaseStatus;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\StockManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseManager
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $items
     */
    public function create(
        Tenant $tenant,
        Supplier $supplier,
        Warehouse $warehouse,
        User $user,
        array $data,
        array $items,
    ): Purchase {
        return DB::transaction(function () use ($tenant, $supplier, $warehouse, $user, $data, $items): Purchase {
            $purchase = $tenant->purchases()->create([
                'supplier_id' => $supplier->id,
                'warehouse_id' => $warehouse->id,
                'user_id' => $user->id,
                'status' => PurchaseStatus::Draft,
                'document_number' => $data['document_number'] ?? null,
                'purchased_at' => $data['purchased_at'],
                'notes' => $data['notes'] ?? null,
                'subtotal' => 0,
                'tax_total' => 0,
                'total' => 0,
            ]);

            $this->syncItems($tenant, $purchase, $items);

            return $purchase->fresh(['items']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $items
     */
    public function update(
        Purchase $purchase,
        Supplier $supplier,
        Warehouse $warehouse,
        array $data,
        array $items,
    ): Purchase {
        return DB::transaction(function () use ($purchase, $supplier, $warehouse, $data, $items): Purchase {
            $purchase = Purchase::query()
                ->whereKey($purchase->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureDraft($purchase, 'editar');

            $purchase->update([
                'supplier_id' => $supplier->id,
                'warehouse_id' => $warehouse->id,
                'document_number' => $data['document_number'] ?? null,
                'purchased_at' => $data['purchased_at'],
                'notes' => $data['notes'] ?? null,
            ]);

            // Un borrador nunca ha movido stock, así que sus líneas se pueden
            // recalcular por completo con el impuesto vigente de cada producto.
            $purchase->items()->delete();

            $this->syncItems($purchase->tenant, $purchase, $items);

            return $purchase->fresh(['items']);
        });
    }

    public function receive(Purchase $purchase, StockManager $stockManager, ?User $user = null): void
    {
        DB::transaction(function () use ($purchase, $stockManager, $user): void {
            $purchase = Purchase::query()
                ->whereKey($purchase->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureDraft($purchase, 'recibir');

            $stockManager->receivePurchase($purchase, $user);

            $purchase->update([
                'status' => PurchaseStatus::Received,
                'received_at' => now(),
            ]);
        });
    }

    public function cancel(Purchase $purchase): void
    {
        $this->ensureDraft($purchase, 'cancelar');

        $purchase->update(['status' => PurchaseStatus::Canceled]);
    }

    private function ensureDraft(Purchase $purchase, string $action): void
    {
        if ($purchase->status !== PurchaseStatus::Draft) {
            throw ValidationException::withMessages([
                'purchase' => "Solo se pueden {$action} compras en borrador.",
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncItems(Tenant $tenant, Purchase $purchase, array $items): void
    {
        $subtotal = 0.0;
        $taxTotal = 0.0;
        $total = 0.0;

        foreach ($items as $item) {
            /** @var Product $product */
            $product = $tenant->products()->with('tax')->findOrFail($item['product_id']);

            $quantity = round((float) $item['quantity'], 3);
            $unitCost = round((float) $item['unit_cost'], 2);

            if ($quantity <= 0) {
                throw ValidationException::withMessages([
                    'items' => 'Las cantidades deben ser mayores que cero.',
                ]);
            }

            // Las compras importadas de factura pueden traer la tasa de impuesto
            // de la línea; en captura manual se usa el impuesto del producto.
            $taxRate = array_key_exists('tax_rate', $item) && $item['tax_rate'] !== null
                ? (float) $item['tax_rate']
                : (float) ($product->tax?->rate ?? 0);

            $taxIncluded = array_key_exists('tax_included', $item)
                ? (bool) $item['tax_included']
                : (bool) ($product->tax?->is_included ?? false);

            $lineTotal = round($quantity * $unitCost, 2);

            if ($taxIncluded) {
                $lineSubtotal = round($lineTotal / (1 + ($taxRate / 100)), 2);
                $lineTax = round($lineTotal - $lineSubtotal, 2);
            } else {
                $lineSubtotal = $lineTotal;
                $lineTax = round($lineSubtotal * ($taxRate / 100), 2);
                $lineTotal = round($lineSubtotal + $lineTax, 2);
            }

            $purchase->items()->create([
                'product_id' => $product->id,
                'product_name' => $product->name,
                'sku' => $product->sku,
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'tax_rate' => $taxRate,
                'tax_included' => $taxIncluded,
                'line_subtotal' => $lineSubtotal,
                'line_tax' => $lineTax,
                'line_total' => $lineTotal,
            ]);

            $subtotal += $lineSubtotal;
            $taxTotal += $lineTax;
            $total += $lineTotal;
        }

        $purchase->update([
            'subtotal' => round($subtotal, 2),
            'tax_total' => round($taxTotal, 2),
            'total' => round($total, 2),
        ]);
    }
}
