<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Billing\PlanAccess;
use App\Services\Inventory\StockManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CatalogImportService
{
    public const MAX_ROWS = 1000;

    /**
     * @var array<string, string>
     */
    public const HEADER_ALIASES = [
        'nombre' => 'name',
        'name' => 'name',
        'sku' => 'sku',
        'codigo_barras' => 'barcode',
        'código_barras' => 'barcode',
        'barcode' => 'barcode',
        'categoria' => 'category',
        'categoría' => 'category',
        'category' => 'category',
        'impuesto' => 'tax',
        'tax' => 'tax',
        'unidad' => 'unit',
        'unit' => 'unit',
        'precio' => 'price',
        'price' => 'price',
        'costo' => 'cost',
        'cost' => 'cost',
        'descripcion' => 'description',
        'descripción' => 'description',
        'description' => 'description',
        'controlar_stock' => 'track_stock',
        'track_stock' => 'track_stock',
        'activo' => 'is_active',
        'is_active' => 'is_active',
        'stock_inicial' => 'initial_stock',
        'initial_stock' => 'initial_stock',
        'stock_minimo' => 'min_stock',
        'min_stock' => 'min_stock',
    ];

    /**
     * @var list<string>
     */
    public const REQUIRED_HEADERS = ['name', 'sku', 'price'];

    /**
     * @var list<string>
     */
    public const TEMPLATE_HEADERS = [
        'nombre',
        'sku',
        'codigo_barras',
        'categoria',
        'impuesto',
        'unidad',
        'precio',
        'costo',
        'descripcion',
        'controlar_stock',
        'activo',
        'stock_inicial',
        'stock_minimo',
    ];

    public function __construct(
        private readonly StockManager $stockManager,
        private readonly PlanAccess $planAccess,
    ) {}

    public function templateCsv(): string
    {
        $lines = [
            implode(',', self::TEMPLATE_HEADERS),
            'Producto de ejemplo,SKU-001,7501234567890,General,IVA 16%,unit,150.00,100.00,Descripción opcional,1,1,10,2',
        ];

        return "\xEF\xBB\xBF".implode("\r\n", $lines)."\r\n";
    }

    public function storagePath(Tenant $tenant, string $file): string
    {
        return "imports/{$tenant->id}/{$file}";
    }

    public function storeUpload(Tenant $tenant, string $contents): string
    {
        $file = (string) Str::uuid().'.csv';

        Storage::disk('local')->put($this->storagePath($tenant, $file), $contents);

        return $file;
    }

    public function exists(Tenant $tenant, string $file): bool
    {
        return Storage::disk('local')->exists($this->storagePath($tenant, $file));
    }

    public function absolutePath(Tenant $tenant, string $file): string
    {
        return Storage::disk('local')->path($this->storagePath($tenant, $file));
    }

    public function deleteUpload(Tenant $tenant, string $file): void
    {
        Storage::disk('local')->delete($this->storagePath($tenant, $file));
    }

    /**
     * @return array{rows: list<array<string, mixed>>, summary: array{total: int, create: int, update: int, error: int}, truncated: bool}
     */
    public function preview(Tenant $tenant, string $path, int $displayLimit = 500): array
    {
        $rows = $this->analyze($tenant, $path);
        $summary = ['total' => count($rows), 'create' => 0, 'update' => 0, 'error' => 0];

        foreach ($rows as $row) {
            $summary[$row['status']]++;
        }

        return [
            'rows' => array_slice($rows, 0, $displayLimit),
            'summary' => $summary,
            'truncated' => count($rows) > $displayLimit,
        ];
    }

    /**
     * @return array{created: int, updated: int, failed: int}
     */
    public function import(Tenant $tenant, string $path, ?Warehouse $warehouse, User $user): array
    {
        $rows = $this->analyze($tenant, $path);
        $valid = array_values(array_filter($rows, fn (array $row): bool => $row['status'] !== 'error'));

        if ($valid === []) {
            return ['created' => 0, 'updated' => 0, 'failed' => count($rows)];
        }

        $needsWarehouse = collect($valid)->contains(
            fn (array $row): bool => $row['track_stock']
                && ((float) $row['initial_stock'] > 0 || (float) $row['min_stock'] > 0),
        );

        if ($needsWarehouse && $warehouse === null) {
            throw ValidationException::withMessages([
                'warehouse_id' => 'Selecciona el almacén para el stock inicial de los productos nuevos.',
            ]);
        }

        $existingSkus = $tenant->products()
            ->pluck('sku')
            ->map(fn ($sku): string => $this->normalize((string) $sku))
            ->all();
        $newProducts = collect($valid)
            ->filter(fn (array $row): bool => ! in_array($this->normalize($row['sku']), $existingSkus, true))
            ->count();
        $this->planAccess->ensureWithinLimit($tenant, 'max_products', count($existingSkus), $newProducts);

        $categories = $this->categoryMap($tenant);
        $taxes = $this->taxMap($tenant);
        $created = 0;
        $updated = 0;

        DB::transaction(function () use ($tenant, $valid, $warehouse, $user, $categories, $taxes, &$created, &$updated): void {
            $existing = $tenant->products()
                ->get()
                ->keyBy(fn (Product $product): string => $this->normalize((string) $product->sku));

            foreach ($valid as $row) {
                $attributes = [
                    'name' => $row['name'],
                    'sku' => $row['sku'],
                    'barcode' => $row['barcode'],
                    'category_id' => $row['category'] !== null ? ($categories[$this->normalize($row['category'])] ?? null) : null,
                    'tax_id' => $row['tax'] !== null ? ($taxes[$this->normalize($row['tax'])] ?? null) : null,
                    'unit' => $row['unit'],
                    'price' => $row['price'],
                    'cost' => $row['cost'],
                    'description' => $row['description'],
                    'track_stock' => $row['track_stock'],
                    'is_active' => $row['is_active'],
                ];

                /** @var Product|null $product */
                $product = $existing->get($this->normalize($row['sku']));

                if ($product !== null) {
                    $product->update($attributes);
                    $updated++;

                    continue;
                }

                $product = $tenant->products()->create($attributes);
                $created++;

                if ($product->track_stock && $warehouse !== null) {
                    $initial = (float) $row['initial_stock'];
                    $min = (float) $row['min_stock'];

                    if ($initial > 0 || $min > 0) {
                        $this->stockManager->recordInitial(
                            $product,
                            $warehouse,
                            $initial,
                            (float) $row['cost'],
                            $user,
                            $min,
                        );
                    }
                }
            }
        });

        return [
            'created' => $created,
            'updated' => $updated,
            'failed' => count($rows) - count($valid),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function analyze(Tenant $tenant, string $path): array
    {
        $rawRows = $this->readCsv($path);
        $categories = $this->categoryMap($tenant);
        $taxes = $this->taxMap($tenant);

        $existingBySku = [];
        $existingBarcodeOwner = [];

        foreach ($tenant->products()->get(['id', 'sku', 'barcode']) as $product) {
            $skuKey = $this->normalize((string) $product->sku);
            $existingBySku[$skuKey] = (int) $product->id;

            if ($product->barcode !== null && trim((string) $product->barcode) !== '') {
                $existingBarcodeOwner[$this->normalize((string) $product->barcode)] = $skuKey;
            }
        }

        $seenSkus = [];
        $seenBarcodes = [];
        $result = [];

        foreach ($rawRows as $index => $raw) {
            $rowNumber = $index + 2;
            $errors = [];
            $get = fn (string $key): string => trim((string) ($raw[$key] ?? ''));

            $name = $get('name');
            $sku = $get('sku');
            $barcode = $get('barcode');
            $category = $get('category');
            $tax = $get('tax');
            $unitRaw = $this->normalize($get('unit'));
            $priceRaw = $get('price');
            $costRaw = $get('cost');
            $description = $get('description');
            $trackStockRaw = $get('track_stock');
            $isActiveRaw = $get('is_active');
            $initialStockRaw = $get('initial_stock');
            $minStockRaw = $get('min_stock');

            if ($name === '') {
                $errors[] = 'El nombre es obligatorio.';
            } elseif (mb_strlen($name) > 255) {
                $errors[] = 'El nombre no puede superar 255 caracteres.';
            }

            if ($sku === '') {
                $errors[] = 'El SKU es obligatorio.';
            } elseif (mb_strlen($sku) > 80) {
                $errors[] = 'El SKU no puede superar 80 caracteres.';
            }

            if ($barcode !== '' && mb_strlen($barcode) > 80) {
                $errors[] = 'El código de barras no puede superar 80 caracteres.';
            }

            if ($description !== '' && mb_strlen($description) > 2000) {
                $errors[] = 'La descripción no puede superar 2000 caracteres.';
            }

            $price = 0.0;

            if ($priceRaw === '' || ! is_numeric($priceRaw)) {
                $errors[] = 'El precio es obligatorio y debe ser numérico.';
            } elseif ((float) $priceRaw < 0) {
                $errors[] = 'El precio no puede ser negativo.';
            } else {
                $price = round((float) $priceRaw, 2);
            }

            $cost = 0.0;

            if ($costRaw !== '') {
                if (! is_numeric($costRaw)) {
                    $errors[] = 'El costo debe ser numérico.';
                } elseif ((float) $costRaw < 0) {
                    $errors[] = 'El costo no puede ser negativo.';
                } else {
                    $cost = round((float) $costRaw, 2);
                }
            }

            $family = config('catalog.units', []);
            $unit = $unitRaw !== '' ? $unitRaw : (string) config('catalog.default_unit', 'unit');

            if (! array_key_exists($unit, $family)) {
                $errors[] = "Unidad no válida: {$unit}.";
            }

            if ($category !== '' && ! array_key_exists($this->normalize($category), $categories)) {
                $errors[] = "Categoría no encontrada: {$category}.";
            }

            if ($tax !== '' && ! array_key_exists($this->normalize($tax), $taxes)) {
                $errors[] = "Impuesto no encontrado: {$tax}.";
            }

            $trackStock = $this->parseBool($trackStockRaw, true);

            if ($trackStock === null) {
                $errors[] = 'controlar_stock debe ser 1/0, sí/no o true/false.';
                $trackStock = true;
            }

            $isActive = $this->parseBool($isActiveRaw, true);

            if ($isActive === null) {
                $errors[] = 'activo debe ser 1/0, sí/no o true/false.';
                $isActive = true;
            }

            $initialStock = $this->parseNonNegative($initialStockRaw, 'stock_inicial', $errors);
            $minStock = $this->parseNonNegative($minStockRaw, 'stock_minimo', $errors);

            $skuKey = $this->normalize($sku);

            if ($sku !== '') {
                if (isset($seenSkus[$skuKey])) {
                    $errors[] = 'SKU duplicado en el archivo.';
                }

                $seenSkus[$skuKey] = true;
            }

            if ($barcode !== '') {
                $barcodeKey = $this->normalize($barcode);

                if (isset($seenBarcodes[$barcodeKey])) {
                    $errors[] = 'Código de barras duplicado en el archivo.';
                }

                $seenBarcodes[$barcodeKey] = true;

                $ownerSku = $existingBarcodeOwner[$barcodeKey] ?? null;

                if ($ownerSku !== null && $ownerSku !== $skuKey) {
                    $errors[] = "El código de barras ya lo usa otro producto (SKU {$ownerSku}).";
                }
            }

            $status = $errors !== []
                ? 'error'
                : (isset($existingBySku[$skuKey]) ? 'update' : 'create');

            $result[] = [
                'row_number' => $rowNumber,
                'name' => $name,
                'sku' => $sku,
                'barcode' => $barcode !== '' ? $barcode : null,
                'category' => $category !== '' ? $category : null,
                'tax' => $tax !== '' ? $tax : null,
                'unit' => $unit,
                'price' => number_format($price, 2, '.', ''),
                'cost' => number_format($cost, 2, '.', ''),
                'description' => $description !== '' ? $description : null,
                'track_stock' => $trackStock,
                'is_active' => $isActive,
                'initial_stock' => $initialStock,
                'min_stock' => $minStock,
                'status' => $status,
                'errors' => $errors,
            ];
        }

        return $result;
    }

    /**
     * @return list<array<string, string>>
     */
    private function readCsv(string $path): array
    {
        $stream = fopen($path, 'rb');

        if ($stream === false) {
            throw ValidationException::withMessages(['file' => 'No se pudo leer el archivo CSV.']);
        }

        try {
            $headerLine = fgets($stream);

            if ($headerLine === false || trim($headerLine) === '') {
                throw ValidationException::withMessages(['file' => 'El archivo CSV está vacío.']);
            }

            $headerLine = preg_replace('/^\xEF\xBB\xBF/', '', $headerLine) ?? $headerLine;
            $delimiter = substr_count($headerLine, ';') > substr_count($headerLine, ',') ? ';' : ',';
            $headerCells = str_getcsv(rtrim($headerLine, "\r\n"), $delimiter, '"', '');
            $headers = [];

            foreach ($headerCells as $index => $header) {
                $key = $this->normalize((string) $header);
                $canonical = self::HEADER_ALIASES[$key] ?? null;

                if ($canonical !== null) {
                    $headers[$index] = $canonical;
                }
            }

            $missing = array_diff(self::REQUIRED_HEADERS, array_values($headers));

            if ($missing !== []) {
                throw ValidationException::withMessages([
                    'file' => 'Faltan columnas obligatorias: '.implode(', ', $missing).'.',
                ]);
            }

            $rows = [];

            while (($cells = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
                if ($cells === [null] || (count($cells) === 1 && trim((string) $cells[0]) === '')) {
                    continue;
                }

                if (count($rows) >= self::MAX_ROWS) {
                    throw ValidationException::withMessages([
                        'file' => 'El archivo supera el máximo de '.self::MAX_ROWS.' filas.',
                    ]);
                }

                $row = [];

                foreach ($headers as $index => $canonical) {
                    $row[$canonical] = (string) ($cells[$index] ?? '');
                }

                $rows[] = $row;
            }

            if ($rows === []) {
                throw ValidationException::withMessages(['file' => 'El archivo no contiene filas de productos.']);
            }

            return $rows;
        } finally {
            fclose($stream);
        }
    }

    /**
     * @return array<string, int>
     */
    private function categoryMap(Tenant $tenant): array
    {
        $map = [];

        foreach ($tenant->categories()->get(['id', 'name']) as $category) {
            $map[$this->normalize((string) $category->name)] = (int) $category->id;
        }

        return $map;
    }

    /**
     * @return array<string, int>
     */
    private function taxMap(Tenant $tenant): array
    {
        $map = [];

        foreach ($tenant->taxes()->get(['id', 'name']) as $tax) {
            $map[$this->normalize((string) $tax->name)] = (int) $tax->id;
        }

        return $map;
    }

    private function parseBool(string $raw, bool $default): ?bool
    {
        $value = $this->normalize($raw);

        if ($value === '') {
            return $default;
        }

        if (in_array($value, ['1', 'true', 'si', 'sí', 'yes'], true)) {
            return true;
        }

        if (in_array($value, ['0', 'false', 'no'], true)) {
            return false;
        }

        return null;
    }

    /**
     * @param  list<string>  $errors
     */
    private function parseNonNegative(string $raw, string $field, array &$errors): string
    {
        if ($raw === '') {
            return '0.000';
        }

        if (! is_numeric($raw)) {
            $errors[] = "{$field} debe ser numérico.";

            return '0.000';
        }

        if ((float) $raw < 0) {
            $errors[] = "{$field} no puede ser negativo.";

            return '0.000';
        }

        return number_format(round((float) $raw, 3), 3, '.', '');
    }

    private function normalize(string $value): string
    {
        return mb_strtolower(trim($value));
    }
}
