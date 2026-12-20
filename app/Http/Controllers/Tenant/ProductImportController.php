<?php

namespace App\Http\Controllers\Tenant;

use App\Models\Warehouse;
use App\Services\Catalog\CatalogImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProductImportController extends TenantController
{
    public function __construct(private readonly CatalogImportService $service) {}

    public function index(): Response
    {
        return Inertia::render('tenant/products/import', [
            'columns' => $this->columns(),
            'templateUrl' => route('tenant.products.import.template'),
            'maxRows' => CatalogImportService::MAX_ROWS,
            'file' => null,
            'preview' => null,
            'warehouses' => [],
            'defaultWarehouseId' => null,
        ]);
    }

    public function template(): HttpResponse
    {
        return response($this->service->templateCsv(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="plantilla-productos.csv"',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:2048', 'mimes:csv,txt'],
        ], [
            'file.required' => 'Selecciona un archivo CSV.',
            'file.mimes' => 'El archivo debe ser CSV.',
            'file.max' => 'El archivo no puede superar 2 MB.',
        ]);

        $tenant = $this->tenant();
        $contents = (string) file_get_contents($request->file('file')->getRealPath());
        $file = $this->service->storeUpload($tenant, $contents);

        return to_route('tenant.products.import.preview', ['file' => $file]);
    }

    public function preview(string $file): Response|RedirectResponse
    {
        $tenant = $this->tenant();

        if (! $this->validFile($file) || ! $this->service->exists($tenant, $file)) {
            abort(404);
        }

        try {
            $preview = $this->service->preview($tenant, $this->service->absolutePath($tenant, $file));
        } catch (ValidationException $exception) {
            $this->service->deleteUpload($tenant, $file);

            return to_route('tenant.products.import.index')->withErrors($exception->errors());
        }

        return Inertia::render('tenant/products/import', [
            'columns' => $this->columns(),
            'templateUrl' => route('tenant.products.import.template'),
            'maxRows' => CatalogImportService::MAX_ROWS,
            'file' => $file,
            'preview' => $preview,
            'warehouses' => $tenant->warehouses()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Warehouse $warehouse): array => [
                    'id' => $warehouse->id,
                    'name' => $warehouse->name,
                ]),
            'defaultWarehouseId' => $tenant->warehouses()->where('is_default', true)->value('id')
                ?? $tenant->warehouses()->orderBy('name')->value('id'),
        ]);
    }

    public function confirm(Request $request, string $file): RedirectResponse
    {
        $tenant = $this->tenant();

        if (! $this->validFile($file) || ! $this->service->exists($tenant, $file)) {
            abort(404);
        }

        $validated = $request->validate([
            'warehouse_id' => [
                'nullable',
                'integer',
                Rule::exists('warehouses', 'id')->where('tenant_id', $tenant->id),
            ],
        ], [
            'warehouse_id.exists' => 'El almacén no pertenece a esta tienda.',
        ]);

        $warehouse = isset($validated['warehouse_id'])
            ? $tenant->warehouses()->find($validated['warehouse_id'])
            : null;

        try {
            $result = $this->service->import(
                $tenant,
                $this->service->absolutePath($tenant, $file),
                $warehouse,
                $request->user(),
            );
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        $this->service->deleteUpload($tenant, $file);

        if ($result['created'] + $result['updated'] === 0) {
            return to_route('tenant.products.index')
                ->with('error', 'No se importó ningún producto: todas las filas tienen errores.');
        }

        $message = "Importación completada: {$result['created']} creados, {$result['updated']} actualizados";

        if ($result['failed'] > 0) {
            $message .= ", {$result['failed']} filas con errores omitidas";
        }

        return to_route('tenant.products.index')->with('success', $message.'.');
    }

    /**
     * @return list<array{key: string, label: string, required: bool, hint: string}>
     */
    private function columns(): array
    {
        return [
            ['key' => 'nombre', 'label' => 'nombre', 'required' => true, 'hint' => 'Nombre del producto'],
            ['key' => 'sku', 'label' => 'sku', 'required' => true, 'hint' => 'Único por tienda; si ya existe se actualiza'],
            ['key' => 'precio', 'label' => 'precio', 'required' => true, 'hint' => 'Mayor o igual a 0'],
            ['key' => 'codigo_barras', 'label' => 'codigo_barras', 'required' => false, 'hint' => 'Único por tienda'],
            ['key' => 'categoria', 'label' => 'categoria', 'required' => false, 'hint' => 'Nombre exacto de una categoría existente'],
            ['key' => 'impuesto', 'label' => 'impuesto', 'required' => false, 'hint' => 'Nombre exacto de un impuesto existente'],
            ['key' => 'unidad', 'label' => 'unidad', 'required' => false, 'hint' => 'unit, kg, g, l, ml, pack o box (default unit)'],
            ['key' => 'costo', 'label' => 'costo', 'required' => false, 'hint' => 'Default 0'],
            ['key' => 'descripcion', 'label' => 'descripcion', 'required' => false, 'hint' => 'Texto opcional'],
            ['key' => 'controlar_stock', 'label' => 'controlar_stock', 'required' => false, 'hint' => '1/0, sí/no (default 1)'],
            ['key' => 'activo', 'label' => 'activo', 'required' => false, 'hint' => '1/0, sí/no (default 1)'],
            ['key' => 'stock_inicial', 'label' => 'stock_inicial', 'required' => false, 'hint' => 'Solo productos nuevos; requiere almacén'],
            ['key' => 'stock_minimo', 'label' => 'stock_minimo', 'required' => false, 'hint' => 'Solo productos nuevos; requiere almacén'],
        ];
    }

    private function validFile(string $file): bool
    {
        return preg_match('/^[A-Za-z0-9\-]+\.csv$/', $file) === 1;
    }
}
