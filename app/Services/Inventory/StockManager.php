<?php

namespace App\Services\Inventory;

use App\Models\Product;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;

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
}
