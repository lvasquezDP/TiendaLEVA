<?php

namespace App\Services\Purchasing;

use App\Enums\SupplierDocumentSource;
use App\Enums\SupplierDocumentStatus;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\SupplierDocument;
use App\Models\SupplierDocumentLine;
use App\Models\SupplierProductMapping;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\PlanAccess;
use App\Services\Inventory\StockManager;
use App\Services\Purchasing\Extraction\ExtractedInvoice;
use App\Services\Purchasing\Extraction\InvoiceExtractorManager;
use App\Services\Purchasing\Extraction\Qr\QrInvoiceData;
use App\Services\Purchasing\Extraction\Qr\QrInvoicePayloadParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class SupplierDocumentManager
{
    public function __construct(
        private readonly InvoiceExtractorManager $extractors,
        private readonly ProductMatcher $matcher,
        private readonly PurchaseManager $purchaseManager,
        private readonly StockManager $stockManager,
        private readonly QrInvoicePayloadParser $qrParser,
        private readonly PlanAccess $planAccess,
    ) {}

    public function upload(Tenant $tenant, ?User $user, UploadedFile $file, ?string $qrPayload = null): SupplierDocument
    {
        $extension = strtolower($file->getClientOriginalExtension());

        $source = match ($extension) {
            'xml' => SupplierDocumentSource::Xml,
            'pdf' => SupplierDocumentSource::Pdf,
            'jpg', 'jpeg', 'png', 'webp' => SupplierDocumentSource::Image,
            default => throw ValidationException::withMessages([
                'file' => 'Formato no soportado. Sube un XML CFDI, un PDF o una foto (JPG, PNG o WebP).',
            ]),
        };

        $mimeType = match ($extension) {
            'xml' => 'application/xml',
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
        };

        $disk = (string) config('purchasing.disk', 'local');
        $path = $file->storeAs(
            'supplier-documents/'.$tenant->id,
            Str::uuid()->toString().'.'.$extension,
            $disk,
        );

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('No se pudo guardar el archivo de la factura.');
        }

        return $tenant->supplierDocuments()->create([
            'uploaded_by' => $user?->id,
            'status' => SupplierDocumentStatus::Uploaded,
            'source' => $source,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $mimeType,
            'size' => $file->getSize(),
            'file_path' => $path,
            'qr_payload' => is_string($qrPayload) && trim($qrPayload) !== '' ? trim($qrPayload) : null,
        ]);
    }

    public function process(SupplierDocument $document): void
    {
        if ($document->status === SupplierDocumentStatus::Confirmed) {
            return;
        }

        $tenant = Tenant::query()->findOrFail($document->tenant_id);

        $document->update([
            'status' => SupplierDocumentStatus::Processing,
            'error_message' => null,
        ]);

        try {
            $invoice = $this->extractors->extract($document);

            if (is_string($document->qr_payload) && trim($document->qr_payload) !== '') {
                $qr = $this->qrParser->parse($document->qr_payload);

                if ($qr !== null) {
                    $invoice = $this->applyQrData($invoice, $qr);
                }
            }

            $supplier = $this->matcher->matchSupplier($tenant, $invoice->supplierDocument, $invoice->supplierName);

            DB::transaction(function () use ($document, $tenant, $invoice, $supplier): void {
                $document->lines()->delete();

                $document->update([
                    'supplier_id' => $supplier?->id,
                    'document_number' => $invoice->documentNumber,
                    'purchased_at' => $invoice->purchasedAt,
                    'currency' => $invoice->currency,
                    'extracted_data' => $invoice->toArray(),
                    'raw_text' => $invoice->rawText,
                    'status' => SupplierDocumentStatus::Review,
                    'error_message' => null,
                    'processed_at' => now(),
                ]);

                foreach ($invoice->lines as $line) {
                    $match = $this->matcher->matchLine($tenant, $supplier, $line);

                    $document->lines()->create([
                        'line_number' => $line->lineNumber,
                        'code' => $line->code,
                        'description' => $line->description,
                        'quantity' => $line->quantity,
                        'unit_cost' => $line->unitCost,
                        'tax_rate' => $line->taxRate,
                        'tax_included' => $line->taxIncluded,
                        'product_id' => $match['product_id'],
                        'match_type' => $match['match_type'],
                        'match_confidence' => $match['match_confidence'],
                        'ignored' => false,
                        'raw_payload' => $line->raw,
                    ]);
                }
            });
        } catch (Throwable $exception) {
            $document->update([
                'status' => SupplierDocumentStatus::Failed,
                'error_message' => Str::limit($exception->getMessage(), 1000),
                'processed_at' => now(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function confirm(SupplierDocument $document, User $user, array $data): Purchase
    {
        return DB::transaction(function () use ($document, $user, $data): Purchase {
            $locked = SupplierDocument::query()
                ->whereKey($document->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== SupplierDocumentStatus::Review) {
                throw ValidationException::withMessages([
                    'document' => 'Este documento no está en revisión o ya fue confirmado.',
                ]);
            }

            $tenant = Tenant::query()->findOrFail($locked->tenant_id);
            $supplier = $tenant->suppliers()->findOrFail($data['supplier_id']);
            $warehouse = $tenant->warehouses()->findOrFail($data['warehouse_id']);

            /** @var Collection<int, SupplierDocumentLine> $lines */
            $lines = $locked->lines()->get()->keyBy('id');
            $purchaseItems = [];
            $updatedLines = [];

            foreach (array_values((array) $data['items']) as $index => $item) {
                $line = $lines->get((int) ($item['id'] ?? 0));

                if ($line === null) {
                    throw ValidationException::withMessages([
                        'items' => 'Una de las líneas no pertenece a este documento.',
                    ]);
                }

                if ((bool) ($item['ignored'] ?? false)) {
                    $line->update(['ignored' => true]);

                    continue;
                }

                $product = isset($item['product_id'])
                    ? $tenant->products()->with('tax')->find($item['product_id'])
                    : null;

                if ($product === null) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_id" => "Selecciona un producto para la línea {$line->line_number}.",
                    ]);
                }

                $quantity = round((float) ($item['quantity'] ?? 0), 3);

                if ($quantity <= 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => "La cantidad de la línea {$line->line_number} debe ser mayor que cero.",
                    ]);
                }

                $unitCost = round((float) ($item['unit_cost'] ?? 0), 2);

                if ($unitCost < 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.unit_cost" => "El costo de la línea {$line->line_number} no puede ser negativo.",
                    ]);
                }

                $taxRate = array_key_exists('tax_rate', $item) && $item['tax_rate'] !== null && $item['tax_rate'] !== ''
                    ? (float) $item['tax_rate']
                    : (float) ($line->tax_rate ?? $product->tax?->rate ?? 0);

                $taxIncluded = array_key_exists('tax_included', $item) && $item['tax_included'] !== null
                    ? (bool) $item['tax_included']
                    : (bool) ($line->tax_included ?? false);

                $originalProductId = $line->product_id !== null ? (int) $line->product_id : null;

                $updates = [
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'tax_rate' => $taxRate,
                    'tax_included' => $taxIncluded,
                    'ignored' => false,
                ];

                if ($originalProductId !== (int) $product->id) {
                    $updates['match_type'] = 'manual';
                    $updates['match_confidence'] = 100;
                }

                $line->update($updates);

                $purchaseItems[] = [
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'tax_rate' => $taxRate,
                    'tax_included' => $taxIncluded,
                ];

                $updatedLines[] = [
                    'line' => $line->fresh(),
                    'product' => $product,
                ];
            }

            if ($purchaseItems === []) {
                throw ValidationException::withMessages([
                    'items' => 'Agrega al menos una línea válida para crear la compra.',
                ]);
            }

            $documentNumber = $data['document_number'] ?? null;

            if (is_string($documentNumber) && trim($documentNumber) === '') {
                $documentNumber = null;
            }

            $purchase = $this->purchaseManager->create(
                $tenant,
                $supplier,
                $warehouse,
                $user,
                [
                    'document_number' => $documentNumber,
                    'purchased_at' => $data['purchased_at'],
                    'notes' => $data['notes'] ?? null,
                ],
                $purchaseItems,
            );

            if ((bool) ($data['receive'] ?? false)) {
                $this->purchaseManager->receive($purchase, $this->stockManager, $user);
            }

            $locked->update([
                'supplier_id' => $supplier->id,
                'warehouse_id' => $warehouse->id,
                'purchase_id' => $purchase->id,
                'document_number' => $documentNumber,
                'purchased_at' => $data['purchased_at'],
                'status' => SupplierDocumentStatus::Confirmed,
                'error_message' => null,
            ]);

            foreach ($updatedLines as $entry) {
                /** @var SupplierDocumentLine $line */
                $line = $entry['line'];
                /** @var Product $product */
                $product = $entry['product'];
                $code = $this->matcher->normalizeCode($line->code);

                if ($code === '') {
                    continue;
                }

                SupplierProductMapping::query()->updateOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'supplier_id' => $supplier->id,
                        'supplier_code' => $code,
                    ],
                    [
                        'product_id' => $product->id,
                        'last_cost' => $line->unit_cost,
                        'last_used_at' => now(),
                    ],
                );
            }

            return $purchase->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createProductForLine(SupplierDocument $document, SupplierDocumentLine $line, array $data): Product
    {
        return DB::transaction(function () use ($document, $line, $data): Product {
            $locked = SupplierDocument::query()
                ->whereKey($document->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== SupplierDocumentStatus::Review) {
                throw ValidationException::withMessages([
                    'document' => 'Solo se puede crear un producto desde una factura en revisión.',
                ]);
            }

            $lockedLine = SupplierDocumentLine::query()
                ->whereKey($line->getKey())
                ->where('supplier_document_id', $locked->id)
                ->lockForUpdate()
                ->firstOrFail();

            $tenant = Tenant::query()->findOrFail($locked->tenant_id);
            $this->planAccess->ensureWithinLimit(
                $tenant,
                'max_products',
                $tenant->products()->count(),
            );
            $barcode = isset($data['barcode']) ? trim((string) $data['barcode']) : '';

            $product = $tenant->products()->create([
                'name' => $data['name'],
                'sku' => $data['sku'],
                'barcode' => $barcode !== '' ? $barcode : null,
                'category_id' => $data['category_id'] ?? null,
                'tax_id' => $data['tax_id'] ?? null,
                'description' => $data['description'] ?? null,
                'unit' => $data['unit'] ?? config('catalog.default_unit', 'unit'),
                'price' => $data['price'],
                'cost' => $data['cost'] ?? $lockedLine->unit_cost ?? 0,
                'track_stock' => (bool) ($data['track_stock'] ?? true),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            $lockedLine->update([
                'product_id' => $product->id,
                'match_type' => 'manual',
                'match_confidence' => 100,
            ]);

            return $product->fresh();
        });
    }

    private function applyQrData(ExtractedInvoice $invoice, QrInvoiceData $qr): ExtractedInvoice
    {
        $meta = $invoice->meta;
        $meta['qr'] = $qr->toArray();

        return new ExtractedInvoice(
            supplierName: $invoice->supplierName,
            supplierDocument: $invoice->supplierDocument ?: $qr->supplierDocument,
            documentNumber: $invoice->documentNumber ?: $qr->uuid,
            purchasedAt: $invoice->purchasedAt,
            currency: $invoice->currency ?: $qr->currency,
            lines: $invoice->lines,
            subtotal: $invoice->subtotal,
            taxTotal: $invoice->taxTotal,
            total: $invoice->total > 0 ? $invoice->total : ($qr->total ?? 0.0),
            meta: $meta,
            rawText: $invoice->rawText,
        );
    }
}
