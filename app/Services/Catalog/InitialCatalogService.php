<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\SeedCatalogItem;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\PlanAccess;
use App\Services\Inventory\StockManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InitialCatalogService
{
    public function __construct(
        private readonly ProductImageService $productImages,
        private readonly StockManager $stockManager,
        private readonly PlanAccess $planAccess,
    ) {}

    /**
     * @param  list<string>  $barcodes
     * @return array{created: int, duplicates: int, categories_created: int, pending_images: int}
     */
    public function import(Tenant $tenant, User $user, array $barcodes, ?int $taxId): array
    {
        $barcodes = array_values(array_unique(array_map(
            fn (mixed $barcode): string => trim((string) $barcode),
            $barcodes,
        )));
        $barcodes = array_values(array_filter($barcodes, fn (string $barcode): bool => $barcode !== ''));

        if ($barcodes === []) {
            throw ValidationException::withMessages([
                'barcodes' => 'Selecciona al menos un producto del catálogo semilla.',
            ]);
        }

        if ($taxId !== null && ! $tenant->taxes()->whereKey($taxId)->exists()) {
            throw ValidationException::withMessages([
                'tax_id' => 'El impuesto no pertenece a esta tienda.',
            ]);
        }

        /** @var Collection<int, SeedCatalogItem> $items */
        $items = SeedCatalogItem::query()
            ->whereIn('barcode', $barcodes)
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        if ($items->isEmpty()) {
            throw ValidationException::withMessages([
                'barcodes' => 'No se encontraron productos del catálogo semilla con esos códigos.',
            ]);
        }

        $existingBarcodes = $tenant->products()
            ->whereNotNull('barcode')
            ->pluck('barcode')
            ->map(fn ($barcode): string => trim((string) $barcode))
            ->flip();

        $candidates = $items
            ->reject(fn (SeedCatalogItem $item): bool => $existingBarcodes->has(trim($item->barcode)))
            ->values();

        $duplicates = $items->count() - $candidates->count();

        if ($candidates->isEmpty()) {
            return ['created' => 0, 'duplicates' => $duplicates, 'categories_created' => 0, 'pending_images' => 0];
        }

        $this->planAccess->ensureWithinLimit($tenant, 'max_products', $tenant->products()->count(), $candidates->count());

        $existingSkus = $tenant->products()
            ->pluck('sku')
            ->mapWithKeys(fn ($sku): array => [mb_strtolower(trim((string) $sku)) => true]);

        $categories = [];
        foreach ($tenant->categories()->get(['id', 'name']) as $category) {
            $categories[$this->normalize((string) $category->name)] = (int) $category->id;
        }

        $created = 0;
        $categoriesCreated = 0;
        $pendingImages = 0;

        DB::transaction(function () use ($tenant, $candidates, $taxId, $existingSkus, &$categories, &$created, &$categoriesCreated, &$pendingImages): void {
            foreach ($candidates as $item) {
                $categoryId = null;
                $categoryName = trim((string) $item->category);

                if ($categoryName !== '') {
                    $key = $this->normalize($categoryName);

                    if (! isset($categories[$key])) {
                        $category = $tenant->categories()->create([
                            'name' => mb_substr($categoryName, 0, 255),
                            'is_active' => true,
                        ]);
                        $categories[$key] = (int) $category->id;
                        $categoriesCreated++;
                    }

                    $categoryId = $categories[$key];
                }

                $sku = $this->uniqueSku($item, $existingSkus);
                $existingSkus[mb_strtolower($sku)] = true;

                /** @var Product $product */
                $product = $tenant->products()->create([
                    'category_id' => $categoryId,
                    'tax_id' => $taxId,
                    'name' => mb_substr($item->name, 0, 255),
                    'brand' => $item->brand !== null ? mb_substr($item->brand, 0, 255) : null,
                    'presentation' => $item->presentation !== null ? mb_substr($item->presentation, 0, 255) : null,
                    'sku' => $sku,
                    'barcode' => $item->barcode,
                    'description' => null,
                    'unit' => $this->productUnit((string) $item->unit),
                    'price' => 0,
                    'cost' => 0,
                    'track_stock' => true,
                    'is_active' => false,
                ]);

                $this->productImages->attachSeedItem($product, $item);

                if (! $item->hasImage()) {
                    $pendingImages++;
                }

                $created++;
            }
        });

        return [
            'created' => $created,
            'duplicates' => $duplicates,
            'categories_created' => $categoriesCreated,
            'pending_images' => $pendingImages,
        ];
    }

    /**
     * @param  list<array{id: int|string, price: mixed, cost?: mixed, tax_id?: mixed, initial_stock?: mixed}>  $rows
     * @return array{updated: int, skipped: int, stock_recorded: int}
     */
    public function capturePrices(Tenant $tenant, User $user, array $rows, ?int $warehouseId): array
    {
        $warehouse = null;

        if ($warehouseId !== null) {
            $warehouse = $tenant->warehouses()->find($warehouseId);

            if ($warehouse === null) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'El almacén no pertenece a esta tienda.',
                ]);
            }
        }

        $ids = collect($rows)->pluck('id')->map(fn ($id): int => (int) $id)->unique()->values();
        /** @var Collection<int, Product> $products */
        $products = Product::query()->whereIn('id', $ids)->get()->keyBy('id');

        $updated = 0;
        $skipped = 0;
        $stockRecorded = 0;

        DB::transaction(function () use ($rows, $products, $tenant, $user, $warehouse, &$updated, &$skipped, &$stockRecorded): void {
            foreach ($rows as $row) {
                $product = $products->get((int) $row['id']);

                if (! $product instanceof Product) {
                    $skipped++;

                    continue;
                }

                if ((float) $product->price > 0) {
                    $skipped++;

                    continue;
                }

                $price = round((float) $row['price'], 2);

                if ($price <= 0) {
                    $skipped++;

                    continue;
                }

                $taxId = $product->tax_id;

                if (array_key_exists('tax_id', $row)) {
                    $taxId = $row['tax_id'] !== null && $row['tax_id'] !== '' ? (int) $row['tax_id'] : null;

                    if ($taxId !== null && ! $tenant->taxes()->whereKey($taxId)->exists()) {
                        throw ValidationException::withMessages([
                            'rows' => 'Uno de los impuestos seleccionados no pertenece a esta tienda.',
                        ]);
                    }
                }

                $cost = array_key_exists('cost', $row) && $row['cost'] !== null && $row['cost'] !== ''
                    ? round((float) $row['cost'], 2)
                    : (float) $product->cost;

                $attributes = [
                    'price' => number_format($price, 2, '.', ''),
                    'cost' => number_format($cost, 2, '.', ''),
                    'tax_id' => $taxId,
                    'is_active' => true,
                ];

                $product->update($attributes);
                $updated++;

                $initialStock = array_key_exists('initial_stock', $row) && $row['initial_stock'] !== null && $row['initial_stock'] !== ''
                    ? round((float) $row['initial_stock'], 3)
                    : 0.0;

                if (
                    $initialStock > 0
                    && $product->track_stock
                    && $warehouse !== null
                    && ! $product->stockMovements()->exists()
                ) {
                    $this->stockManager->recordInitial($product, $warehouse, $initialStock, $cost, $user, 0);
                    $stockRecorded++;
                }
            }
        });

        return ['updated' => $updated, 'skipped' => $skipped, 'stock_recorded' => $stockRecorded];
    }

    public function productUnit(string $seedUnit): string
    {
        $normalized = $this->normalize($seedUnit);
        $units = config('catalog.units', []);

        $map = [
            'pieza' => 'unit',
            'pza' => 'unit',
            'unidad' => 'unit',
            'unit' => 'unit',
            'kilogramo' => 'kg',
            'kilo' => 'kg',
            'kg' => 'kg',
            'gramo' => 'g',
            'g' => 'g',
            'litro' => 'l',
            'l' => 'l',
            'mililitro' => 'ml',
            'ml' => 'ml',
            'paquete' => 'pack',
            'pack' => 'pack',
            'caja' => 'box',
            'box' => 'box',
        ];

        $candidate = $map[$normalized] ?? $normalized;

        return array_key_exists($candidate, $units) ? $candidate : (string) config('catalog.default_unit', 'unit');
    }

    private function uniqueSku(SeedCatalogItem $item, Collection $existingSkus): string
    {
        $base = 'SEM-'.trim($item->barcode);
        $base = mb_substr($base, 0, 72);
        $sku = $base;
        $suffix = 2;

        while ($existingSkus->has(mb_strtolower($sku))) {
            $sku = mb_substr($base, 0, 70).'-'.$suffix;
            $suffix++;
        }

        return $sku;
    }

    private function normalize(string $value): string
    {
        return Str::lower(trim($value));
    }
}
