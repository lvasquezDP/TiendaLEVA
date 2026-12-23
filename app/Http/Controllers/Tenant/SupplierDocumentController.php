<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\SupplierDocumentSource;
use App\Http\Requests\Tenant\ConfirmSupplierDocumentRequest;
use App\Http\Requests\Tenant\CreateSupplierDocumentProductRequest;
use App\Http\Requests\Tenant\StoreSupplierDocumentRequest;
use App\Http\Requests\Tenant\StoreSupplierQrRequest;
use App\Jobs\ProcessSupplierDocument;
use App\Models\Category;
use App\Models\Product;
use App\Models\SupplierDocument;
use App\Models\SupplierDocumentLine;
use App\Models\Tax;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Services\Purchasing\Extraction\Qr\QrCodeDecoder;
use App\Services\Purchasing\Extraction\Qr\QrInvoicePayloadParser;
use App\Services\Purchasing\ProductMatcher;
use App\Services\Purchasing\SupplierDocumentManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupplierDocumentController extends TenantController
{
    public function index(): Response
    {
        $tenant = $this->tenant();

        $documents = $tenant->supplierDocuments()
            ->with('supplier:id,name')
            ->latest('id')
            ->paginate(20)
            ->through(fn (SupplierDocument $document): array => [
                'id' => $document->id,
                'status' => $document->status->value,
                'status_label' => $document->status->label(),
                'source' => $document->source->value,
                'source_label' => $document->source->label(),
                'document_number' => $document->document_number,
                'purchased_at' => $document->purchased_at?->toDateString(),
                'supplier' => $document->supplier?->name,
                'original_name' => $document->original_name,
                'total' => $document->extracted_data['total'] ?? null,
                'created_at' => $document->created_at?->toIso8601String(),
            ]);

        return Inertia::render('tenant/supplier-documents/index', [
            'documents' => $documents,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('tenant/supplier-documents/create', [
            'maxFileSizeKb' => (int) config('purchasing.max_file_size_kb', 10_240),
            'ocrEnabled' => $this->ocrEnabled(),
            'qrEnabled' => (bool) config('purchasing.qr.enabled', true),
            'qrData' => session('qr_scan'),
        ]);
    }

    public function store(StoreSupplierDocumentRequest $request, SupplierDocumentManager $manager): RedirectResponse
    {
        $validated = $request->validated();

        $document = $manager->upload(
            $this->tenant(),
            $request->user(),
            $request->file('file'),
            $validated['qr_payload'] ?? null,
        );

        ProcessSupplierDocument::dispatch($document->id);

        return to_route('tenant.supplier-documents.show', $document)
            ->with('success', 'Documento subido. Revisa las líneas antes de confirmar.');
    }

    public function decodeQr(
        StoreSupplierQrRequest $request,
        QrCodeDecoder $decoder,
        QrInvoicePayloadParser $parser,
        ProductMatcher $matcher,
    ): RedirectResponse {
        try {
            $payload = $decoder->decode($request->file('qr_file'));
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages([
                'qr_file' => $exception->getMessage(),
            ]);
        }

        $qr = $parser->parse($payload);

        if ($qr === null) {
            throw ValidationException::withMessages([
                'qr_file' => 'El QR se leyó, pero no contiene datos reconocibles de una factura.',
            ]);
        }

        $supplier = $matcher->matchSupplier($this->tenant(), $qr->supplierDocument);

        return back()->with('qr_scan', array_merge($qr->toArray(), [
            'payload' => $qr->raw,
            'supplier_id' => $supplier?->id,
            'supplier_name' => $supplier?->name,
        ]));
    }

    public function storeProduct(
        CreateSupplierDocumentProductRequest $request,
        SupplierDocument $supplierDocument,
        SupplierDocumentManager $manager,
    ): RedirectResponse {
        $validated = $request->validated();
        $line = $supplierDocument->lines()->findOrFail($validated['line_id']);

        $product = $manager->createProductForLine($supplierDocument, $line, $validated);

        return to_route('tenant.supplier-documents.show', $supplierDocument)
            ->with('success', "Producto {$product->name} creado y relacionado con la línea.");
    }

    public function show(SupplierDocument $supplierDocument): Response
    {
        $tenant = $this->tenant();

        $supplierDocument->load([
            'supplier:id,name',
            'purchase:id,status',
            'warehouse:id,name',
            'lines.product:id,name,sku',
        ]);

        $extracted = $supplierDocument->extracted_data ?? [];

        return Inertia::render('tenant/supplier-documents/show', [
            'document' => [
                'id' => $supplierDocument->id,
                'status' => $supplierDocument->status->value,
                'status_label' => $supplierDocument->status->label(),
                'source' => $supplierDocument->source->value,
                'source_label' => $supplierDocument->source->label(),
                'original_name' => $supplierDocument->original_name,
                'previewable' => in_array($supplierDocument->source, [SupplierDocumentSource::Pdf, SupplierDocumentSource::Image], true),
                'document_number' => $supplierDocument->document_number,
                'purchased_at' => $supplierDocument->purchased_at?->toDateString(),
                'currency' => $supplierDocument->currency,
                'error_message' => $supplierDocument->error_message,
                'supplier_id' => $supplierDocument->supplier_id,
                'supplier_name' => $supplierDocument->supplier?->name ?? ($extracted['supplier_name'] ?? null),
                'supplier_document' => $extracted['supplier_document'] ?? null,
                'warehouse_id' => $supplierDocument->warehouse_id,
                'purchase_id' => $supplierDocument->purchase_id,
                'extracted' => $extracted === [] ? null : [
                    'supplier_name' => $extracted['supplier_name'] ?? null,
                    'supplier_document' => $extracted['supplier_document'] ?? null,
                    'document_number' => $extracted['document_number'] ?? null,
                    'purchased_at' => $extracted['purchased_at'] ?? null,
                    'currency' => $extracted['currency'] ?? null,
                    'subtotal' => $extracted['subtotal'] ?? null,
                    'tax_total' => $extracted['tax_total'] ?? null,
                    'total' => $extracted['total'] ?? null,
                    'uuid' => $extracted['meta']['uuid'] ?? null,
                    'version' => $extracted['meta']['version'] ?? null,
                    'extractor' => $extracted['meta']['extractor'] ?? ($supplierDocument->source === SupplierDocumentSource::Xml ? 'cfdi' : null),
                    'document_type' => $extracted['meta']['document_type'] ?? null,
                    'ticket_layout' => $extracted['meta']['ticket_layout'] ?? null,
                ],
                'lines' => $supplierDocument->lines->map(fn (SupplierDocumentLine $line): array => [
                    'id' => $line->id,
                    'line_number' => $line->line_number,
                    'code' => $line->code,
                    'description' => $line->description,
                    'quantity' => (float) $line->quantity,
                    'unit_cost' => (string) $line->unit_cost,
                    'tax_rate' => (float) ($line->tax_rate ?? 0),
                    'tax_included' => (bool) $line->tax_included,
                    'product_id' => $line->product_id,
                    'product_name' => $line->product?->name,
                    'product_sku' => $line->product?->sku,
                    'match_type' => $line->match_type,
                    'match_confidence' => $line->match_confidence !== null ? (float) $line->match_confidence : null,
                    'ignored' => (bool) $line->ignored,
                ]),
            ],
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
                ->get(['id', 'name', 'sku', 'barcode', 'cost', 'tax_id'])
                ->map(fn (Product $product): array => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'barcode' => $product->barcode,
                    'cost' => $product->cost,
                    'tax_rate' => $product->tax?->rate ?? '0',
                    'tax_included' => (bool) ($product->tax?->is_included ?? false),
                ]),
            'defaultWarehouseId' => $supplierDocument->warehouse_id
                ?? $tenant->warehouses()->where('is_default', true)->value('id')
                ?? $tenant->warehouses()->orderBy('name')->value('id'),
            'categories' => $tenant->categories()
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Category $category): array => [
                    'id' => $category->id,
                    'name' => $category->name,
                ]),
            'taxes' => $tenant->taxes()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'rate', 'is_included'])
                ->map(fn (Tax $tax): array => [
                    'id' => $tax->id,
                    'name' => $tax->name,
                    'rate' => $tax->rate,
                    'is_included' => (bool) $tax->is_included,
                ]),
            'units' => config('catalog.units', []),
            'today' => now()->toDateString(),
        ]);
    }

    public function confirm(
        ConfirmSupplierDocumentRequest $request,
        SupplierDocument $supplierDocument,
        SupplierDocumentManager $manager,
    ): RedirectResponse {
        $validated = $request->validated();
        $receive = (bool) ($validated['receive'] ?? false);

        $purchase = $manager->confirm($supplierDocument, $request->user(), $validated);

        return to_route('tenant.purchases.show', $purchase)
            ->with(
                'success',
                $receive
                    ? 'Documento confirmado. La compra fue recibida y el stock se actualizó.'
                    : 'Documento importado como compra en borrador.',
            );
    }

    public function file(SupplierDocument $supplierDocument): StreamedResponse
    {
        $disk = Storage::disk((string) config('purchasing.disk', 'local'));

        abort_unless($disk->exists($supplierDocument->file_path), 404);

        return $disk->download($supplierDocument->file_path, $supplierDocument->original_name);
    }

    public function preview(SupplierDocument $supplierDocument): StreamedResponse
    {
        abort_unless(in_array($supplierDocument->source, [SupplierDocumentSource::Pdf, SupplierDocumentSource::Image], true), 404);

        $disk = Storage::disk((string) config('purchasing.disk', 'local'));

        abort_unless($disk->exists($supplierDocument->file_path), 404);

        $extension = strtolower(pathinfo($supplierDocument->original_name, PATHINFO_EXTENSION));
        $mimeType = match ($extension) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => null,
        };

        abort_if($mimeType === null, 404);

        return $disk->response(
            $supplierDocument->file_path,
            $supplierDocument->original_name,
            [
                'Content-Type' => $mimeType,
                'X-Content-Type-Options' => 'nosniff',
            ],
            'inline',
        );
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

    private function ocrEnabled(): bool
    {
        foreach (['tesseract', 'cloud_ocr', 'ai_vision'] as $driver) {
            if ((bool) config("purchasing.extractors.{$driver}.enabled", false)) {
                return true;
            }
        }

        return false;
    }
}
