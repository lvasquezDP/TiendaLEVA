<?php

namespace App\Services\Inventory;

use App\Models\CreditNote;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockManager
{
    public function recordInitial(
        Product $product,
        Warehouse $warehouse,
        float $quantity,
        float $unitCost = 0,
        ?User $user = null,
        float $minQuantity = 0,
    ): void {
        if (! $product->track_stock) {
            return;
        }

        if ($quantity <= 0 && $minQuantity <= 0) {
            return;
        }

        abort_unless((int) $warehouse->tenant_id === (int) $product->tenant_id, 403);

        DB::transaction(function () use ($product, $warehouse, $quantity, $unitCost, $user, $minQuantity): void {
            $stock = Stock::query()->firstOrCreate(
                [
                    'tenant_id' => $product->tenant_id,
                    'warehouse_id' => $warehouse->id,
                    'product_id' => $product->id,
                ],
                [
                    'quantity' => 0,
                    'min_quantity' => $minQuantity,
                ],
            );

            if ($minQuantity > 0) {
                $stock->update(['min_quantity' => $minQuantity]);
            }

            if ($quantity <= 0) {
                return;
            }

            $stock->increment('quantity', $quantity);

            StockMovement::query()->create([
                'tenant_id' => $product->tenant_id,
                'warehouse_id' => $warehouse->id,
                'product_id' => $product->id,
                'user_id' => $user?->id,
                'type' => StockMovement::TYPE_INITIAL,
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'notes' => 'Stock inicial',
            ]);
        });
    }

    public function adjust(
        Product $product,
        Warehouse $warehouse,
        float $newQuantity,
        ?User $user = null,
        ?string $notes = null,
    ): ?StockMovement {
        if (! $product->track_stock) {
            throw ValidationException::withMessages([
                'product_id' => 'Este producto no controla stock.',
            ]);
        }

        abort_unless((int) $warehouse->tenant_id === (int) $product->tenant_id, 403);

        $newQuantity = round(max(0, $newQuantity), 3);

        return DB::transaction(function () use ($product, $warehouse, $newQuantity, $user, $notes): ?StockMovement {
            $stock = Stock::query()
                ->where('tenant_id', $product->tenant_id)
                ->where('warehouse_id', $warehouse->id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->first();

            $current = (float) ($stock?->quantity ?? 0);
            $delta = round($newQuantity - $current, 3);

            if (abs($delta) < 0.0005) {
                return null;
            }

            if ($stock === null) {
                $stock = Stock::query()->create([
                    'tenant_id' => $product->tenant_id,
                    'warehouse_id' => $warehouse->id,
                    'product_id' => $product->id,
                    'quantity' => 0,
                    'min_quantity' => 0,
                ]);
            }

            $stock->update(['quantity' => $newQuantity]);

            return StockMovement::query()->create([
                'tenant_id' => $product->tenant_id,
                'warehouse_id' => $warehouse->id,
                'product_id' => $product->id,
                'user_id' => $user?->id,
                'type' => StockMovement::TYPE_ADJUSTMENT,
                'quantity' => $delta,
                'unit_cost' => $product->cost,
                'notes' => $notes ?: 'Ajuste manual',
            ]);
        });
    }

    public function transfer(
        Product $product,
        Warehouse $from,
        Warehouse $to,
        float $quantity,
        ?User $user = null,
        ?string $notes = null,
    ): void {
        if (! $product->track_stock) {
            throw ValidationException::withMessages([
                'product_id' => 'Este producto no controla stock.',
            ]);
        }

        abort_unless(
            (int) $from->tenant_id === (int) $product->tenant_id
                && (int) $to->tenant_id === (int) $product->tenant_id,
            403,
        );

        if ($from->id === $to->id) {
            throw ValidationException::withMessages([
                'to_warehouse_id' => 'El almacén de destino debe ser distinto al de origen.',
            ]);
        }

        $quantity = round($quantity, 3);

        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'La cantidad debe ser mayor que cero.',
            ]);
        }

        DB::transaction(function () use ($product, $from, $to, $quantity, $user, $notes): void {
            $source = Stock::query()
                ->where('tenant_id', $product->tenant_id)
                ->where('warehouse_id', $from->id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->first();

            if ($source === null || (float) $source->quantity < $quantity) {
                throw ValidationException::withMessages([
                    'quantity' => 'No hay stock suficiente en el almacén de origen.',
                ]);
            }

            $destination = Stock::query()
                ->where('tenant_id', $product->tenant_id)
                ->where('warehouse_id', $to->id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->first();

            if ($destination === null) {
                $destination = Stock::query()->create([
                    'tenant_id' => $product->tenant_id,
                    'warehouse_id' => $to->id,
                    'product_id' => $product->id,
                    'quantity' => 0,
                    'min_quantity' => 0,
                ]);
            }

            $source->decrement('quantity', $quantity);
            $destination->increment('quantity', $quantity);

            StockMovement::query()->create([
                'tenant_id' => $product->tenant_id,
                'warehouse_id' => $from->id,
                'product_id' => $product->id,
                'user_id' => $user?->id,
                'type' => StockMovement::TYPE_TRANSFER_OUT,
                'quantity' => -$quantity,
                'unit_cost' => $product->cost,
                'notes' => $notes ?: 'Transferencia a '.$to->name,
            ]);

            StockMovement::query()->create([
                'tenant_id' => $product->tenant_id,
                'warehouse_id' => $to->id,
                'product_id' => $product->id,
                'user_id' => $user?->id,
                'type' => StockMovement::TYPE_TRANSFER_IN,
                'quantity' => $quantity,
                'unit_cost' => $product->cost,
                'notes' => $notes ?: 'Transferencia desde '.$from->name,
            ]);
        });
    }

    public function receivePurchase(Purchase $purchase, ?User $user = null): void
    {
        $purchase->loadMissing('items.product');

        DB::transaction(function () use ($purchase, $user): void {
            foreach ($purchase->items as $item) {
                $product = $item->product;

                if ($product === null || (int) $product->tenant_id !== (int) $purchase->tenant_id) {
                    throw ValidationException::withMessages([
                        'purchase' => 'Uno de los productos de la compra ya no existe.',
                    ]);
                }

                if (! $product->track_stock) {
                    continue;
                }

                $stock = Stock::query()
                    ->where('tenant_id', $purchase->tenant_id)
                    ->where('warehouse_id', $purchase->warehouse_id)
                    ->where('product_id', $product->id)
                    ->lockForUpdate()
                    ->first();

                if ($stock === null) {
                    $stock = Stock::query()->create([
                        'tenant_id' => $purchase->tenant_id,
                        'warehouse_id' => $purchase->warehouse_id,
                        'product_id' => $product->id,
                        'quantity' => 0,
                        'min_quantity' => 0,
                    ]);
                }

                $stock->increment('quantity', $item->quantity);

                StockMovement::query()->create([
                    'tenant_id' => $purchase->tenant_id,
                    'warehouse_id' => $purchase->warehouse_id,
                    'product_id' => $product->id,
                    'user_id' => $user?->id,
                    'type' => StockMovement::TYPE_PURCHASE,
                    'quantity' => $item->quantity,
                    'unit_cost' => $item->unit_cost,
                    'notes' => 'Compra #'.$purchase->id,
                    'reference_type' => Purchase::class,
                    'reference_id' => $purchase->id,
                ]);
            }
        });
    }

    /**
     * Descuenta el stock de una venta aceptada. Si no hay existencia suficiente
     * la venta se registra igual (política de sobreventa offline) y se devuelven
     * los conflictos para que la venta quede marcada como needs_review.
     *
     * @return array<int, array<string, string>>
     */
    public function recordSale(Sale $sale, ?User $user = null): array
    {
        $sale->loadMissing('items.product');
        $conflicts = [];

        DB::transaction(function () use ($sale, $user, &$conflicts): void {
            foreach ($sale->items as $item) {
                $product = $item->product;

                if ($product === null || (int) $product->tenant_id !== (int) $sale->tenant_id) {
                    throw ValidationException::withMessages([
                        'items' => 'Uno de los productos de la venta ya no existe.',
                    ]);
                }

                if (! $product->track_stock) {
                    continue;
                }

                $stock = Stock::query()
                    ->where('tenant_id', $sale->tenant_id)
                    ->where('warehouse_id', $sale->warehouse_id)
                    ->where('product_id', $product->id)
                    ->lockForUpdate()
                    ->first();

                if ($stock === null) {
                    $stock = Stock::query()->create([
                        'tenant_id' => $sale->tenant_id,
                        'warehouse_id' => $sale->warehouse_id,
                        'product_id' => $product->id,
                        'quantity' => 0,
                        'min_quantity' => 0,
                    ]);
                }

                $available = (float) $stock->quantity;
                $quantity = round((float) $item->quantity, 3);

                if ($available < $quantity) {
                    $conflicts[] = [
                        'type' => 'insufficient_stock',
                        'product_uuid' => $product->uuid,
                        'product_name' => $product->name,
                        'requested' => number_format($quantity, 3, '.', ''),
                        'available' => number_format(max(0, $available), 3, '.', ''),
                    ];
                }

                $stock->decrement('quantity', $quantity);

                StockMovement::query()->create([
                    'tenant_id' => $sale->tenant_id,
                    'warehouse_id' => $sale->warehouse_id,
                    'product_id' => $product->id,
                    'user_id' => $user?->id,
                    'type' => StockMovement::TYPE_SALE,
                    'quantity' => -$quantity,
                    'unit_cost' => $product->cost,
                    'notes' => 'Venta '.$sale->folio(),
                    'reference_type' => Sale::class,
                    'reference_id' => $sale->id,
                ]);
            }
        });

        return $conflicts;
    }

    /**
     * Devuelve al almacén de la venta las cantidades de una nota de crédito.
     * Los movimientos son positivos, de tipo `return` y referencian a la nota.
     */
    public function recordReturn(CreditNote $creditNote, ?User $user = null): void
    {
        $creditNote->loadMissing('items.product');

        DB::transaction(function () use ($creditNote, $user): void {
            foreach ($creditNote->items as $item) {
                $product = $item->product;

                if ($product === null || (int) $product->tenant_id !== (int) $creditNote->tenant_id) {
                    continue;
                }

                if (! $product->track_stock) {
                    continue;
                }

                $quantity = round((float) $item->quantity, 3);

                if ($quantity <= 0) {
                    continue;
                }

                $stock = Stock::query()
                    ->where('tenant_id', $creditNote->tenant_id)
                    ->where('warehouse_id', $creditNote->warehouse_id)
                    ->where('product_id', $product->id)
                    ->lockForUpdate()
                    ->first();

                if ($stock === null) {
                    $stock = Stock::query()->create([
                        'tenant_id' => $creditNote->tenant_id,
                        'warehouse_id' => $creditNote->warehouse_id,
                        'product_id' => $product->id,
                        'quantity' => 0,
                        'min_quantity' => 0,
                    ]);
                }

                $stock->increment('quantity', $quantity);

                StockMovement::query()->create([
                    'tenant_id' => $creditNote->tenant_id,
                    'warehouse_id' => $creditNote->warehouse_id,
                    'product_id' => $product->id,
                    'user_id' => $user?->id,
                    'type' => StockMovement::TYPE_RETURN,
                    'quantity' => $quantity,
                    'unit_cost' => $product->cost,
                    'notes' => 'Devolución '.$creditNote->folio(),
                    'reference_type' => CreditNote::class,
                    'reference_id' => $creditNote->id,
                ]);
            }
        });
    }
}
