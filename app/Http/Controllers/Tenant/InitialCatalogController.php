<?php

namespace App\Http\Controllers\Tenant;

use App\Models\Product;
use App\Models\SeedCatalogItem;
use App\Services\Billing\PlanAccess;
use App\Services\Catalog\InitialCatalogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class InitialCatalogController extends TenantController
{
    public function index(Request $request, PlanAccess $planAccess): Response
    {
        $tenant = $this->tenant();
        $category = $request->string('category')->trim()->toString();
        $search = $request->string('search')->trim()->toString();

        $baseQuery = SeedCatalogItem::query()
            ->when($category !== '', fn ($query) => $query->where('category', $category))
            ->when($search !== '', fn ($query) => $query->search($search));

        $matchingBarcodes = (clone $baseQuery)->orderBy('name')->pluck('barcode')->values()->all();

        $items = (clone $baseQuery)
            ->orderBy('category')
            ->orderBy('name')
            ->paginate(36)
            ->withQueryString()
            ->through(fn (SeedCatalogItem $item): array => [
                'id' => $item->id,
                'barcode' => $item->barcode,
                'name' => $item->name,
                'brand' => $item->brand,
                'presentation' => $item->presentation,
                'category' => $item->category,
                'unit' => $item->unit,
                'unit_label' => config('catalog.units.'.$this->seedUnitKey($item->unit), $item->unit),
                'has_image' => $item->hasImage(),
                'image_url' => $item->hasImage() ? route('tenant.products.catalog.image', $item) : null,
                'source' => $item->source,
                'source_url' => $item->source_url,
            ]);

        $existingBarcodes = $tenant->products()
            ->whereNotNull('barcode')
            ->pluck('barcode')
            ->map(fn ($barcode): string => trim((string) $barcode))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return Inertia::render('tenant/products/initial-catalog', [
            'categories' => SeedCatalogItem::query()
                ->whereNotNull('category')
                ->where('category', '!=', '')
                ->select('category')
                ->selectRaw('COUNT(*) as total')
                ->groupBy('category')
                ->orderBy('category')
                ->get()
                ->map(fn ($row): array => [
                    'name' => $row->category,
                    'total' => (int) $row->total,
                ])
                ->values(),
            'items' => $items,
            'matchingBarcodes' => $matchingBarcodes,
            'existingBarcodes' => $existingBarcodes,
            'filters' => ['category' => $category, 'search' => $search],
            'totalSeedItems' => SeedCatalogItem::query()->count(),
            'totalSeedWithImage' => SeedCatalogItem::query()
                ->where('image_status', SeedCatalogItem::IMAGE_DOWNLOADED)
                ->count(),
            'taxes' => $tenant->taxes()->orderBy('name')->get(['id', 'name', 'rate', 'is_included']),
            'productCount' => $tenant->products()->count(),
            'productLimit' => $planAccess->limit($tenant, 'max_products'),
        ]);
    }

    public function import(Request $request, InitialCatalogService $service): RedirectResponse
    {
        $tenant = $this->tenant();

        $validated = $request->validate([
            'barcodes' => ['required', 'array', 'min:1', 'max:5000'],
            'barcodes.*' => ['required', 'string', 'max:80'],
            'tax_id' => [
                'nullable',
                'integer',
                Rule::exists('taxes', 'id')->where('tenant_id', $tenant->id),
            ],
        ], [
            'barcodes.required' => 'Selecciona al menos un producto del catálogo inicial.',
            'barcodes.min' => 'Selecciona al menos un producto del catálogo inicial.',
            'tax_id.exists' => 'El impuesto no pertenece a esta tienda.',
        ]);

        $result = $service->import(
            $tenant,
            $request->user(),
            $validated['barcodes'],
            isset($validated['tax_id']) ? (int) $validated['tax_id'] : null,
        );

        if ($result['created'] === 0) {
            return to_route('tenant.products.catalog.index')
                ->with('error', "No se crearon productos nuevos: {$result['duplicates']} ya existían en tu tienda.");
        }

        $message = "Se cargaron {$result['created']} productos del catálogo inicial. Captura su precio para activarlos.";
        if ($result['duplicates'] > 0) {
            $message .= " Se omitieron {$result['duplicates']} duplicados.";
        }

        return to_route('tenant.products.catalog.price-capture')->with('success', $message);
    }

    public function priceCapture(Request $request): Response
    {
        $tenant = $this->tenant();
        $search = $request->string('search')->trim()->toString();

        $products = Product::query()
            ->with(['category:id,name', 'tax:id,name,rate'])
            ->withCount('stockMovements as stock_movements_count')
            ->where('price', '<=', 0)
            ->search($search)
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Product $product): array => [
                'id' => $product->id,
                'name' => $product->name,
                'brand' => $product->brand,
                'presentation' => $product->presentation,
                'barcode' => $product->barcode,
                'sku' => $product->sku,
                'category' => $product->category?->name,
                'unit' => $product->unit,
                'unit_label' => config('catalog.units.'.$product->unit, $product->unit),
                'tax_id' => $product->tax_id,
                'price' => $product->price,
                'cost' => $product->cost,
                'track_stock' => $product->track_stock,
                'has_stock' => (int) $product->stock_movements_count > 0,
                'image_url' => $product->hasImage()
                    ? route('tenant.products.image', ['product' => $product->id, 'v' => $product->imageVersion()])
                    : null,
            ]);

        return Inertia::render('tenant/products/price-capture', [
            'products' => $products,
            'filters' => ['search' => $search],
            'pendingCount' => Product::query()->where('price', '<=', 0)->count(),
            'taxes' => $tenant->taxes()->orderBy('name')->get(['id', 'name', 'rate', 'is_included']),
            'warehouses' => $tenant->warehouses()->orderBy('name')->get(['id', 'name', 'is_default']),
            'defaultWarehouseId' => $tenant->warehouses()->where('is_default', true)->value('id')
                ?? $tenant->warehouses()->orderBy('name')->value('id'),
        ]);
    }

    public function savePrices(Request $request, InitialCatalogService $service): RedirectResponse
    {
        $tenant = $this->tenant();

        $validated = $request->validate([
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.id' => ['required', 'integer'],
            'rows.*.price' => ['required', 'numeric', 'gt:0'],
            'rows.*.cost' => ['nullable', 'numeric', 'min:0'],
            'rows.*.tax_id' => [
                'nullable',
                'integer',
                Rule::exists('taxes', 'id')->where('tenant_id', $tenant->id),
            ],
            'rows.*.initial_stock' => ['nullable', 'numeric', 'min:0'],
            'warehouse_id' => [
                'nullable',
                'integer',
                Rule::exists('warehouses', 'id')->where('tenant_id', $tenant->id),
            ],
        ], [
            'rows.required' => 'Captura al menos un precio antes de guardar.',
            'rows.min' => 'Captura al menos un precio antes de guardar.',
            'rows.*.price.required' => 'El precio es obligatorio.',
            'rows.*.price.numeric' => 'El precio debe ser numérico.',
            'rows.*.price.gt' => 'El precio debe ser mayor que cero.',
            'rows.*.cost.numeric' => 'El costo debe ser numérico.',
            'rows.*.cost.min' => 'El costo no puede ser negativo.',
            'rows.*.tax_id.exists' => 'El impuesto no pertenece a esta tienda.',
            'rows.*.initial_stock.numeric' => 'El stock inicial debe ser numérico.',
            'rows.*.initial_stock.min' => 'El stock inicial no puede ser negativo.',
            'warehouse_id.exists' => 'El almacén no pertenece a esta tienda.',
        ]);

        $result = $service->capturePrices(
            $tenant,
            $request->user(),
            $validated['rows'],
            isset($validated['warehouse_id']) ? (int) $validated['warehouse_id'] : null,
        );

        if ($result['updated'] === 0) {
            return back()->with('error', 'No se actualizó ningún producto: revisa los precios capturados.');
        }

        $message = "Se activaron {$result['updated']} productos con precio.";
        if ($result['stock_recorded'] > 0) {
            $message .= " Se registró stock inicial en {$result['stock_recorded']}.";
        }
        if ($result['skipped'] > 0) {
            $message .= " Se omitieron {$result['skipped']} productos que ya tenían precio.";
        }

        return to_route('tenant.products.catalog.price-capture')->with('success', $message);
    }

    public function image(SeedCatalogItem $seedItem): HttpResponse
    {
        $path = $seedItem->image_thumb_path ?: $seedItem->image_path;

        if (! $seedItem->hasImage() || ! is_string($path)) {
            abort(404);
        }

        $disk = Storage::disk((string) config('catalog.seed.disk', 'local'));

        if (! $disk->exists($path)) {
            abort(404);
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = $extension === 'png' ? 'image/png' : ($extension === 'webp' ? 'image/webp' : 'image/jpeg');

        return response($disk->get($path), 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function seedUnitKey(string $unit): string
    {
        return match (mb_strtolower(trim($unit))) {
            'pieza' => 'unit',
            'kilogramo', 'kilo' => 'kg',
            'gramo' => 'g',
            'litro' => 'l',
            'mililitro' => 'ml',
            'paquete' => 'pack',
            'caja' => 'box',
            default => mb_strtolower(trim($unit)),
        };
    }
}
