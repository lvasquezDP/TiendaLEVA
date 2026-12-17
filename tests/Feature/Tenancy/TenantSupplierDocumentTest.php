<?php

namespace Tests\Feature\Tenancy;

use App\Enums\PurchaseStatus;
use App\Enums\SupplierDocumentStatus;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Stock;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierDocument;
use App\Models\SupplierProductMapping;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Purchasing\Extraction\Ocr\ProcessResult;
use App\Services\Purchasing\Extraction\Ocr\ProcessRunner;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeOcrProcessRunner;
use Tests\TestCase;

class TenantSupplierDocumentTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

    private Warehouse $warehouse;

    private Supplier $supplier;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->tenant = Tenant::factory()->create();
        $this->owner = User::factory()->create();

        $this->tenant->memberships()->create([
            'user_id' => $this->owner->id,
            'role' => 'owner',
        ]);

        app(TenantProvisioner::class)->provision($this->tenant);
        $this->warehouse = $this->tenant->warehouses()->firstOrFail();

        $tax = $this->tenant->taxes()->create([
            'name' => 'IVA 16%',
            'rate' => 16,
            'is_included' => false,
            'is_active' => true,
        ]);

        $this->supplier = $this->tenant->suppliers()->create([
            'name' => 'Proveedor Prueba SA',
            'document' => 'AAA010101AAA',
            'is_active' => true,
        ]);

        $this->product = $this->tenant->products()->create([
            'name' => 'Café molido 500g',
            'sku' => 'CAF-001',
            'barcode' => '7501234567890',
            'unit' => 'unit',
            'price' => 150,
            'cost' => 100,
            'tax_id' => $tax->id,
            'track_stock' => true,
            'is_active' => true,
        ]);

        $this->actingAs($this->owner);
        $this->withHeader('X-Tenant', $this->tenant->slug);
    }

    public function test_uploading_cfdi_xml_extracts_invoice_and_matches_supplier_and_product(): void
    {
        $document = $this->uploadXml($this->cfdi());

        $this->assertSame(SupplierDocumentStatus::Review, $document->status);
        $this->assertSame($this->supplier->id, $document->supplier_id);
        $this->assertSame('F-123', $document->document_number);
        $this->assertSame('2026-12-15', $document->purchased_at?->toDateString());
        $this->assertSame('MXN', $document->currency);
        $this->assertEquals(200, $document->extracted_data['subtotal']);
        $this->assertEquals(32, $document->extracted_data['tax_total']);
        $this->assertEquals(232, $document->extracted_data['total']);
        $this->assertSame('UUID-CFDI-123', $document->extracted_data['meta']['uuid']);

        $line = $document->lines->firstOrFail();

        $this->assertSame(1, $document->lines->count());
        $this->assertSame('CAF-001', $line->code);
        $this->assertSame('Café molido 500g', $line->description);
        $this->assertEquals(2, (float) $line->quantity);
        $this->assertEquals(100, (float) $line->unit_cost);
        $this->assertEquals(16, (float) $line->tax_rate);
        $this->assertSame($this->product->id, $line->product_id);
        $this->assertSame('sku', $line->match_type);

        $this->get(route('tenant.supplier-documents.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/supplier-documents/index')
                ->has('documents.data', 1));

        $this->get(route('tenant.supplier-documents.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('tenant/supplier-documents/create'));

        $this->get(route('tenant.supplier-documents.show', $document))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/supplier-documents/show')
                ->where('document.status', 'review')
                ->where('document.document_number', 'F-123')
                ->where('document.supplier_id', $this->supplier->id)
                ->has('document.lines', 1)
                ->where('document.lines.0.product_id', $this->product->id)
                ->where('document.lines.0.match_type', 'sku'));

        $this->get(route('tenant.supplier-documents.file', $document))->assertOk();
        $this->get(route('tenant.supplier-documents.preview', $document))->assertNotFound();
    }

    public function test_it_matches_lines_by_barcode_and_description(): void
    {
        $xml = $this->cfdi([
            'lines' => [
                [
                    'code' => '7501234567890',
                    'description' => 'Producto identificado por código de barras',
                    'qty' => 1,
                    'price' => 100,
                    'tax' => 0.16,
                ],
                [
                    'code' => 'SIN-CODIGO',
                    'description' => 'Café molido 500g',
                    'qty' => 2,
                    'price' => 100,
                    'tax' => 0.16,
                ],
            ],
        ]);

        $document = $this->uploadXml($xml);

        $lines = $document->lines()->get();

        $this->assertSame('barcode', $lines[0]->match_type);
        $this->assertSame($this->product->id, $lines[0]->product_id);

        $this->assertSame('name', $lines[1]->match_type);
        $this->assertSame($this->product->id, $lines[1]->product_id);
    }

    public function test_confirming_invoice_creates_draft_purchase_with_invoice_line_tax_without_moving_stock(): void
    {
        $document = $this->uploadXml($this->cfdi([
            'lines' => [
                [
                    'code' => 'CAF-001',
                    'description' => 'Café molido 500g',
                    'qty' => 2,
                    'price' => 100,
                    'tax' => 0.08,
                ],
            ],
        ]));

        $this->post(route('tenant.supplier-documents.confirm', $document), $this->confirmPayload($document))
            ->assertRedirect(route('tenant.purchases.show', Purchase::query()->firstOrFail()))
            ->assertSessionHas('success');

        $document->refresh();
        $purchase = Purchase::query()->with('items')->firstOrFail();

        $this->assertSame(SupplierDocumentStatus::Confirmed, $document->status);
        $this->assertSame($purchase->id, $document->purchase_id);
        $this->assertSame($this->supplier->id, $document->supplier_id);
        $this->assertSame($this->warehouse->id, $document->warehouse_id);
        $this->assertSame(PurchaseStatus::Draft, $purchase->status);
        $this->assertSame('F-123', $purchase->document_number);
        $this->assertSame('2026-12-15', $purchase->purchased_at->toDateString());

        // El producto tiene IVA 16%, pero la compra respeta el 8% de la factura.
        $this->assertEquals(200, (float) $purchase->subtotal);
        $this->assertEquals(16, (float) $purchase->tax_total);
        $this->assertEquals(216, (float) $purchase->total);

        $item = $purchase->items->firstOrFail();
        $this->assertSame($this->product->id, $item->product_id);
        $this->assertEquals(2, (float) $item->quantity);
        $this->assertEquals(100, (float) $item->unit_cost);
        $this->assertEquals(8, (float) $item->tax_rate);
        $this->assertFalse($item->tax_included);

        $this->assertDatabaseMissing('stock_movements', [
            'tenant_id' => $this->tenant->id,
            'reference_type' => Purchase::class,
            'reference_id' => $purchase->id,
        ]);
        $this->assertSame(0, Stock::query()->count());
    }

    public function test_confirming_and_receiving_adds_stock_and_prevents_double_confirmation(): void
    {
        $document = $this->uploadXml($this->cfdi());
        $payload = $this->confirmPayload($document, ['receive' => true]);

        $this->post(route('tenant.supplier-documents.confirm', $document), $payload)
            ->assertRedirect(route('tenant.purchases.show', Purchase::query()->firstOrFail()))
            ->assertSessionHas('success');

        $purchase = Purchase::query()->firstOrFail();
        $document->refresh();

        $this->assertSame(SupplierDocumentStatus::Confirmed, $document->status);
        $this->assertSame($purchase->id, $document->purchase_id);
        $this->assertSame(PurchaseStatus::Received, $purchase->status);

        $stock = Stock::query()
            ->where('product_id', $this->product->id)
            ->where('warehouse_id', $this->warehouse->id)
            ->firstOrFail();

        $this->assertEquals(2, (float) $stock->quantity);

        $movement = StockMovement::query()
            ->where('reference_type', Purchase::class)
            ->where('reference_id', $purchase->id)
            ->firstOrFail();

        $this->assertSame(StockMovement::TYPE_PURCHASE, $movement->type);
        $this->assertEquals(2, (float) $movement->quantity);

        $secondPayload = $payload;
        $secondPayload['document_number'] = null;

        $this->post(route('tenant.supplier-documents.confirm', $document), $secondPayload)
            ->assertSessionHasErrors('document');

        $this->assertSame(1, Purchase::query()->count());
        $this->assertSame(1, StockMovement::query()->where('reference_type', Purchase::class)->count());
        $this->assertEquals(2, (float) $stock->fresh()->quantity);
    }

    public function test_supplier_product_mapping_is_saved_and_reused_on_next_invoice(): void
    {
        $first = $this->uploadXml($this->cfdi([
            'lines' => [
                [
                    'code' => 'PROV-ABC',
                    'description' => 'Descripción rara del proveedor',
                    'qty' => 3,
                    'price' => 50,
                    'tax' => 0.16,
                ],
            ],
        ]));

        $line = $first->lines->firstOrFail();

        $this->assertNull($line->product_id);
        $this->assertNull($line->match_type);

        $payload = $this->confirmPayload($first);
        $payload['items'][0]['product_id'] = $this->product->id;

        $this->post(route('tenant.supplier-documents.confirm', $first), $payload)
            ->assertSessionHasNoErrors();

        $line->refresh();

        $this->assertSame('manual', $line->match_type);
        $this->assertSame($this->product->id, $line->product_id);

        $mapping = SupplierProductMapping::query()
            ->where('supplier_id', $this->supplier->id)
            ->where('supplier_code', 'PROV-ABC')
            ->firstOrFail();

        $this->assertSame($this->product->id, $mapping->product_id);

        $second = $this->uploadXml($this->cfdi([
            'folio' => '124',
            'lines' => [
                [
                    'code' => 'PROV-ABC',
                    'description' => 'Otra descripción distinta',
                    'qty' => 1,
                    'price' => 55,
                    'tax' => 0.16,
                ],
            ],
        ]));

        $matched = $second->lines->firstOrFail();

        $this->assertSame($this->product->id, $matched->product_id);
        $this->assertSame('mapping', $matched->match_type);
        $this->assertEquals(100, (float) $matched->match_confidence);
    }

    public function test_confirming_rejects_duplicate_document_number_unless_previous_purchase_is_canceled(): void
    {
        $existing = $this->tenant->purchases()->create([
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'user_id' => $this->owner->id,
            'status' => PurchaseStatus::Draft,
            'document_number' => 'F-123',
            'purchased_at' => '2026-12-01',
            'subtotal' => 0,
            'tax_total' => 0,
            'total' => 0,
        ]);

        $document = $this->uploadXml($this->cfdi());
        $payload = $this->confirmPayload($document);

        $this->post(route('tenant.supplier-documents.confirm', $document), $payload)
            ->assertSessionHasErrors('document_number');

        $this->assertSame(SupplierDocumentStatus::Review, $document->fresh()->status);
        $this->assertSame(1, Purchase::query()->count());

        $existing->update(['status' => PurchaseStatus::Canceled]);

        $this->post(route('tenant.supplier-documents.confirm', $document), $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertSame(SupplierDocumentStatus::Confirmed, $document->fresh()->status);
        $this->assertSame(2, Purchase::query()->count());
    }

    public function test_invalid_xml_marks_document_as_failed(): void
    {
        $response = $this->post(route('tenant.supplier-documents.store'), [
            'file' => UploadedFile::fake()->createWithContent('factura.xml', 'esto no es xml'),
        ]);

        $document = SupplierDocument::query()->withoutGlobalScope('tenant')->latest('id')->firstOrFail();

        $response->assertRedirect(route('tenant.supplier-documents.show', $document));

        $this->assertSame(SupplierDocumentStatus::Failed, $document->status);
        $this->assertNotNull($document->error_message);
        $this->assertSame(0, $document->lines()->count());

        $this->get(route('tenant.supplier-documents.show', $document))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/supplier-documents/show')
                ->where('document.status', 'failed'));
    }

    public function test_upload_rejects_unsupported_files(): void
    {
        $this->post(route('tenant.supplier-documents.store'), [
            'file' => UploadedFile::fake()->createWithContent('factura.docx', 'contenido'),
        ])->assertSessionHasErrors('file');

        $this->assertDatabaseCount('supplier_documents', 0);
        $this->assertDatabaseCount('supplier_document_lines', 0);
    }

    public function test_supplier_documents_are_isolated_between_tenants(): void
    {
        $other = Tenant::factory()->create();
        $otherOwner = User::factory()->create();
        $other->memberships()->create([
            'user_id' => $otherOwner->id,
            'role' => 'owner',
        ]);
        app(TenantProvisioner::class)->provision($other);

        $this->actingAs($otherOwner);
        $this->withHeader('X-Tenant', $other->slug);

        $this->post(route('tenant.supplier-documents.store'), [
            'file' => UploadedFile::fake()->createWithContent('ajena.xml', $this->cfdi()),
        ])->assertRedirect();

        $otherDocument = SupplierDocument::query()->withoutGlobalScope('tenant')->latest('id')->firstOrFail();

        $this->actingAs($this->owner);
        $this->withHeader('X-Tenant', $this->tenant->slug);

        $this->get(route('tenant.supplier-documents.show', $otherDocument))->assertNotFound();
        $this->get(route('tenant.supplier-documents.file', $otherDocument))->assertNotFound();
        $this->get(route('tenant.supplier-documents.preview', $otherDocument))->assertNotFound();
        $this->post(route('tenant.supplier-documents.products.store', $otherDocument), [
            'line_id' => 1,
            'name' => 'Producto ajeno',
            'sku' => 'AJENO-QR',
            'unit' => 'unit',
            'price' => '10',
            'cost' => '5',
        ])->assertNotFound();
        $this->post(route('tenant.supplier-documents.confirm', $otherDocument), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'purchased_at' => '2026-12-15',
            'items' => [],
        ])->assertNotFound();
    }

    public function test_confirming_rejects_cross_tenant_references(): void
    {
        $other = Tenant::factory()->create();
        app(TenantProvisioner::class)->provision($other);

        $otherSupplier = $other->suppliers()->create(['name' => 'Proveedor ajeno', 'is_active' => true]);
        $otherWarehouse = $other->warehouses()->firstOrFail();
        $otherProduct = $other->products()->create([
            'name' => 'Producto ajeno',
            'sku' => 'AJENO-1',
            'unit' => 'unit',
            'price' => 10,
            'cost' => 5,
            'track_stock' => true,
            'is_active' => true,
        ]);

        $document = $this->uploadXml($this->cfdi());
        $payload = $this->confirmPayload($document, [
            'supplier_id' => $otherSupplier->id,
            'warehouse_id' => $otherWarehouse->id,
        ]);
        $payload['items'][0]['product_id'] = $otherProduct->id;

        $this->post(route('tenant.supplier-documents.confirm', $document), $payload)
            ->assertSessionHasErrors(['supplier_id', 'warehouse_id', 'items.0.product_id']);

        $this->assertSame(SupplierDocumentStatus::Review, $document->fresh()->status);
        $this->assertSame(0, Purchase::query()->count());
    }

    public function test_uploading_image_ticket_runs_tesseract_and_loads_review_lines(): void
    {
        $text = implode("\n", [
            'PROVEEDOR PRUEBA SA',
            'RFC: AAA010101AAA',
            'Ticket: T-9001',
            'Fecha: 15/12/2026',
            'Moneda: MXN',
            '2 x Café molido 500g $100.00 $200.00',
            'Subtotal $200.00',
            'IVA 16% $32.00',
            'Total $232.00',
        ]);

        $fake = $this->fakeOcr(function (array $command) use ($text): ProcessResult {
            if (basename($command[0]) === 'tesseract') {
                return new ProcessResult(true, 0, $text);
            }

            return new ProcessResult(false, 1, '', 'Comando inesperado');
        });

        $document = $this->uploadDocument('ticket.png', 'imagen-falsa');

        $this->assertSame(SupplierDocumentStatus::Review, $document->status);
        $this->assertSame('image', $document->source->value);
        $this->assertStringContainsString('Café molido 500g', (string) $document->raw_text);
        $this->assertSame($this->supplier->id, $document->supplier_id);
        $this->assertSame('T-9001', $document->document_number);
        $this->assertSame('2026-12-15', $document->purchased_at?->toDateString());
        $this->assertSame('MXN', $document->currency);
        $this->assertEquals(200, $document->extracted_data['subtotal']);
        $this->assertEquals(32, $document->extracted_data['tax_total']);
        $this->assertEquals(232, $document->extracted_data['total']);
        $this->assertSame('tesseract', $document->extracted_data['meta']['extractor']);

        $line = $document->lines->firstOrFail();

        $this->assertSame(1, $document->lines->count());
        $this->assertNull($line->code);
        $this->assertSame('Café molido 500g', $line->description);
        $this->assertEquals(2, (float) $line->quantity);
        $this->assertEquals(100, (float) $line->unit_cost);
        $this->assertEquals(16, (float) $line->tax_rate);
        $this->assertFalse($line->tax_included);
        $this->assertSame($this->product->id, $line->product_id);
        $this->assertSame('name', $line->match_type);

        $this->assertCount(1, $fake->commands);
        $this->assertSame('tesseract', basename($fake->commands[0][0]));
        $this->assertContains('stdout', $fake->commands[0]);
        $this->assertContains('spa+eng', $fake->commands[0]);
        $this->assertMatchesRegularExpression('/documento\.png$/', $fake->commands[0][1]);

        $this->get(route('tenant.supplier-documents.show', $document))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/supplier-documents/show')
                ->where('document.status', 'review')
                ->where('document.previewable', true)
                ->where('document.extracted.extractor', 'tesseract')
                ->has('document.lines', 1));

        $preview = $this->get(route('tenant.supplier-documents.preview', $document));
        $preview->assertOk();
        $this->assertStringStartsWith('image/png', (string) $preview->headers->get('Content-Type'));
    }

    public function test_pdf_with_text_uses_pdftotext_without_tesseract(): void
    {
        $text = implode("\n", [
            'PROVEEDOR PRUEBA SA',
            'RFC: AAA010101AAA',
            'Factura: F-555',
            'Fecha: 16/12/2026',
            'Moneda: MXN',
            'CAF-001 Café molido 500g 2 $100.00 $200.00',
            'Subtotal $200.00',
            'IVA 16% $32.00',
            'Total $232.00',
        ]);

        $fake = $this->fakeOcr(function (array $command) use ($text): ProcessResult {
            if (basename($command[0]) === 'pdftotext') {
                return new ProcessResult(true, 0, $text);
            }

            return new ProcessResult(false, 1, '', 'Tesseract no debería ejecutarse');
        });

        $document = $this->uploadDocument('factura.pdf', '%PDF-1.4 falso');

        $this->assertSame(SupplierDocumentStatus::Review, $document->status);
        $this->assertSame('pdf', $document->source->value);
        $this->assertSame($this->supplier->id, $document->supplier_id);
        $this->assertSame('F-555', $document->document_number);
        $this->assertSame('2026-12-16', $document->purchased_at?->toDateString());
        $this->assertSame('MXN', $document->currency);
        $this->assertEquals(200, $document->extracted_data['subtotal']);
        $this->assertEquals(32, $document->extracted_data['tax_total']);
        $this->assertEquals(232, $document->extracted_data['total']);

        $line = $document->lines->firstOrFail();

        $this->assertSame('CAF-001', $line->code);
        $this->assertSame('Café molido 500g', $line->description);
        $this->assertEquals(2, (float) $line->quantity);
        $this->assertEquals(100, (float) $line->unit_cost);
        $this->assertEquals(16, (float) $line->tax_rate);
        $this->assertSame($this->product->id, $line->product_id);
        $this->assertSame('sku', $line->match_type);

        $this->assertCount(1, $fake->commands);
        $this->assertSame('pdftotext', basename($fake->commands[0][0]));
        $this->assertContains('-layout', $fake->commands[0]);

        $this->get(route('tenant.supplier-documents.show', $document))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/supplier-documents/show')
                ->where('document.previewable', true));

        $preview = $this->get(route('tenant.supplier-documents.preview', $document));
        $preview->assertOk();
        $this->assertStringStartsWith('application/pdf', (string) $preview->headers->get('Content-Type'));
    }

    public function test_scanned_pdf_falls_back_to_pdftoppm_and_tesseract_pages(): void
    {
        $pageOne = implode("\n", [
            'PROVEEDOR PRUEBA SA',
            'RFC: AAA010101AAA',
            'Ticket: T-777',
            'Fecha: 17/12/2026',
            '1 x Café molido 500g $50.00 $50.00',
            'Subtotal $50.00',
            'IVA 16% $8.00',
            'Total $58.00',
        ]);

        $fake = $this->fakeOcr(function (array $command) use ($pageOne): ProcessResult {
            $binary = basename($command[0]);

            if ($binary === 'pdftotext') {
                return new ProcessResult(true, 0, " \n\f \n");
            }

            if ($binary === 'pdftoppm') {
                $prefix = $command[count($command) - 1];
                file_put_contents($prefix.'-1.png', 'pagina-1');
                file_put_contents($prefix.'-2.png', 'pagina-2');

                return new ProcessResult(true, 0, '');
            }

            if ($binary === 'tesseract') {
                $input = $command[1] ?? '';

                return new ProcessResult(
                    true,
                    0,
                    str_ends_with($input, 'pagina-1.png') ? $pageOne : 'Gracias por su compra',
                );
            }

            return new ProcessResult(false, 1, '', 'Comando inesperado');
        });

        $document = $this->uploadDocument('escaneada.pdf', '%PDF-1.4 escaneado');

        $this->assertSame(SupplierDocumentStatus::Review, $document->status);
        $this->assertSame($this->supplier->id, $document->supplier_id);
        $this->assertSame('T-777', $document->document_number);
        $this->assertSame('2026-12-17', $document->purchased_at?->toDateString());
        $this->assertEquals(50, $document->extracted_data['subtotal']);
        $this->assertEquals(8, $document->extracted_data['tax_total']);
        $this->assertEquals(58, $document->extracted_data['total']);
        $this->assertStringContainsString('Gracias por su compra', (string) $document->raw_text);

        $line = $document->lines->firstOrFail();
        $this->assertEquals(1, (float) $line->quantity);
        $this->assertEquals(50, (float) $line->unit_cost);
        $this->assertEquals(16, (float) $line->tax_rate);

        $binaries = array_map(fn (array $command): string => basename($command[0]), $fake->commands);
        $this->assertSame(['pdftotext', 'pdftoppm', 'tesseract', 'tesseract'], $binaries);

        $tesseractInputs = array_values(array_map(
            fn (array $command): string => $command[1],
            array_filter($fake->commands, fn (array $command): bool => basename($command[0]) === 'tesseract'),
        ));

        $this->assertStringEndsWith('pagina-1.png', $tesseractInputs[0]);
        $this->assertStringEndsWith('pagina-2.png', $tesseractInputs[1]);
    }

    public function test_tesseract_failure_marks_image_as_failed(): void
    {
        $this->fakeOcr(fn (array $command): ProcessResult => new ProcessResult(false, 127, '', 'tesseract: command not found'));

        $document = $this->uploadDocument('ticket.jpg', 'foto-falsa');

        $this->assertSame(SupplierDocumentStatus::Failed, $document->status);
        $this->assertStringContainsString('Tesseract', (string) $document->error_message);
        $this->assertSame(0, $document->lines()->count());
        $this->assertNull($document->raw_text);
    }

    public function test_ocr_text_without_detectable_lines_fails_with_clear_message(): void
    {
        $this->fakeOcr(fn (array $command): ProcessResult => new ProcessResult(true, 0, "SOLO ENCABEZADO\nTotal \$100.00"));

        $document = $this->uploadDocument('borrosa.png', 'foto-falsa');

        $this->assertSame(SupplierDocumentStatus::Failed, $document->status);
        $this->assertStringContainsString('No se detectaron líneas', (string) $document->error_message);
        $this->assertSame(0, $document->lines()->count());
    }

    public function test_qr_scan_decodes_sat_payload_and_prefills_supplier_and_header(): void
    {
        $payload = 'https://verificacfdi.facturaelectronica.sat.gob.mx/default.aspx'
            .'?id=11111111-2222-3333-4444-555555555555&re=AAA010101AAA&rr=BBB010101BBB&tt=232.00&fe=abc123';

        $fake = $this->fakeOcr(function (array $command) use ($payload): ProcessResult {
            if (basename($command[0]) === 'zbarimg') {
                return new ProcessResult(true, 0, $payload."\n");
            }

            return new ProcessResult(false, 1, '', 'Comando inesperado');
        });

        $response = $this->from(route('tenant.supplier-documents.create'))
            ->post(route('tenant.supplier-documents.qr'), [
                'qr_file' => UploadedFile::fake()->createWithContent('qr.png', 'imagen-qr'),
            ]);

        $response->assertRedirect(route('tenant.supplier-documents.create'));
        $response->assertSessionHas('qr_scan');

        $qrScan = session('qr_scan');

        $this->assertSame($payload, $qrScan['payload']);
        $this->assertSame('11111111-2222-3333-4444-555555555555', $qrScan['uuid']);
        $this->assertSame('AAA010101AAA', $qrScan['supplier_document']);
        $this->assertEquals(232, $qrScan['total']);
        $this->assertSame($this->supplier->id, $qrScan['supplier_id']);
        $this->assertSame($this->supplier->name, $qrScan['supplier_name']);
        $this->assertSame('zbarimg', basename($fake->commands[0][0]));
        $this->assertContains('--raw', $fake->commands[0]);

        $this->get(route('tenant.supplier-documents.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/supplier-documents/create')
                ->where('qrData.uuid', '11111111-2222-3333-4444-555555555555')
                ->where('qrData.supplier_name', $this->supplier->name)
                ->where('ocrEnabled', true)
                ->where('qrEnabled', true));
    }

    public function test_qr_decode_failure_returns_validation_error(): void
    {
        $this->fakeOcr(fn (array $command): ProcessResult => new ProcessResult(false, 4, '', 'no QR found'));

        $this->from(route('tenant.supplier-documents.create'))
            ->post(route('tenant.supplier-documents.qr'), [
                'qr_file' => UploadedFile::fake()->createWithContent('qr.png', 'sin-qr'),
            ])
            ->assertRedirect(route('tenant.supplier-documents.create'))
            ->assertSessionHasErrors('qr_file');
    }

    public function test_uploading_image_with_qr_payload_uses_qr_header_when_ocr_does_not_detect_it(): void
    {
        $text = implode("\n", [
            'PROVEEDOR PRUEBA SA',
            '2 x Café molido 500g $100.00 $200.00',
            'IVA 16% $32.00',
            'Total $232.00',
        ]);

        $this->fakeOcr(fn (array $command): ProcessResult => new ProcessResult(true, 0, $text));

        $payload = 'https://verificacfdi.facturaelectronica.sat.gob.mx/default.aspx'
            .'?id=11111111-2222-3333-4444-555555555555&re=AAA010101AAA&rr=BBB010101BBB&tt=232.00&fe=abc123';

        $document = $this->uploadDocument('ticket.png', 'foto-falsa', $payload);

        $this->assertSame(SupplierDocumentStatus::Review, $document->status);
        $this->assertSame($this->supplier->id, $document->supplier_id);
        $this->assertSame('11111111-2222-3333-4444-555555555555', $document->document_number);
        $this->assertSame('MXN', $document->currency);
        $this->assertNull($document->purchased_at);
        $this->assertEquals(232, $document->extracted_data['total']);
        $this->assertSame('11111111-2222-3333-4444-555555555555', $document->extracted_data['meta']['qr']['uuid']);
        $this->assertSame('AAA010101AAA', $document->extracted_data['meta']['qr']['supplier_document']);
        $this->assertSame(1, $document->lines->count());
    }

    public function test_tesseract_integration_can_be_disabled_from_config(): void
    {
        config(['purchasing.extractors.tesseract.enabled' => false]);

        $this->post(route('tenant.supplier-documents.store'), [
            'file' => UploadedFile::fake()->createWithContent('ticket.png', 'foto-falsa'),
        ])->assertSessionHasErrors('file');

        $this->assertDatabaseCount('supplier_documents', 0);

        $this->get(route('tenant.supplier-documents.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/supplier-documents/create')
                ->where('ocrEnabled', false)
                ->where('qrEnabled', true));

        $document = $this->uploadXml($this->cfdi());

        $this->assertSame(SupplierDocumentStatus::Review, $document->status);
    }

    public function test_creating_product_from_review_line_relates_it_without_moving_stock(): void
    {
        $category = $this->tenant->categories()->create([
            'name' => 'Bebidas',
            'is_active' => true,
        ]);
        $tax = $this->tenant->taxes()->firstOrFail();
        $document = $this->uploadXml($this->cfdi());
        $line = $document->lines->firstOrFail();

        $this->post(route('tenant.supplier-documents.products.store', $document), [
            'line_id' => $line->id,
            'name' => 'Café nuevo',
            'sku' => 'CAF-NEW',
            'barcode' => '7509999999999',
            'category_id' => $category->id,
            'tax_id' => $tax->id,
            'description' => 'Producto creado desde factura',
            'unit' => 'unit',
            'price' => '120',
            'cost' => '90',
            'track_stock' => true,
            'is_active' => true,
        ])->assertRedirect(route('tenant.supplier-documents.show', $document))
            ->assertSessionHas('success');

        $product = $this->tenant->products()->where('sku', 'CAF-NEW')->firstOrFail();

        $this->assertSame('Café nuevo', $product->name);
        $this->assertSame('7509999999999', $product->barcode);
        $this->assertSame($category->id, $product->category_id);
        $this->assertSame($tax->id, $product->tax_id);
        $this->assertTrue($product->track_stock);
        $this->assertEquals(120, (float) $product->price);
        $this->assertEquals(90, (float) $product->cost);

        $line->refresh();

        $this->assertSame($product->id, $line->product_id);
        $this->assertSame('manual', $line->match_type);
        $this->assertEquals(100, (float) $line->match_confidence);

        $this->assertSame(0, Stock::query()->count());
        $this->assertSame(0, StockMovement::query()->count());

        $this->get(route('tenant.supplier-documents.show', $document))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('tenant/supplier-documents/show')
                ->has('categories', 1)
                ->has('taxes', 1)
                ->where('document.lines.0.product_id', $product->id));
    }

    public function test_creating_product_from_review_rejects_duplicate_sku_and_cross_tenant_references(): void
    {
        $other = Tenant::factory()->create();
        app(TenantProvisioner::class)->provision($other);
        $otherCategory = $other->categories()->create(['name' => 'Categoría ajena', 'is_active' => true]);
        $otherTax = $other->taxes()->create([
            'name' => 'IVA ajeno',
            'rate' => 16,
            'is_included' => false,
            'is_active' => true,
        ]);

        $document = $this->uploadXml($this->cfdi());
        $line = $document->lines->firstOrFail();

        $this->post(route('tenant.supplier-documents.products.store', $document), [
            'line_id' => $line->id,
            'name' => 'Producto duplicado',
            'sku' => 'CAF-001',
            'barcode' => '7501234567890',
            'category_id' => $otherCategory->id,
            'tax_id' => $otherTax->id,
            'unit' => 'unit',
            'price' => '10',
            'cost' => '5',
        ])->assertSessionHasErrors(['sku', 'barcode', 'category_id', 'tax_id']);

        $this->assertSame(1, $this->tenant->products()->count());
        $this->assertSame($this->product->id, $line->fresh()->product_id);
    }

    public function test_creating_product_from_review_requires_document_in_review(): void
    {
        $document = $this->uploadXml($this->cfdi());
        $line = $document->lines->firstOrFail();

        $this->post(route('tenant.supplier-documents.confirm', $document), $this->confirmPayload($document))
            ->assertRedirect();

        $this->post(route('tenant.supplier-documents.products.store', $document), [
            'line_id' => $line->id,
            'name' => 'Producto tarde',
            'sku' => 'TARDE-1',
            'unit' => 'unit',
            'price' => '10',
            'cost' => '5',
        ])->assertSessionHasErrors('document');

        $this->assertFalse($this->tenant->products()->where('sku', 'TARDE-1')->exists());
    }

    /**
     * @param  callable(array<int, string>, int): ProcessResult  $handler
     */
    private function fakeOcr(callable $handler): FakeOcrProcessRunner
    {
        $fake = new FakeOcrProcessRunner($handler);
        $this->app->instance(ProcessRunner::class, $fake);

        return $fake;
    }

    private function uploadDocument(string $name, string $contents, ?string $qrPayload = null): SupplierDocument
    {
        $payload = [
            'file' => UploadedFile::fake()->createWithContent($name, $contents),
        ];

        if ($qrPayload !== null) {
            $payload['qr_payload'] = $qrPayload;
        }

        $response = $this->post(route('tenant.supplier-documents.store'), $payload);

        $document = SupplierDocument::query()
            ->withoutGlobalScope('tenant')
            ->latest('id')
            ->firstOrFail();

        $response->assertRedirect(route('tenant.supplier-documents.show', $document));

        return $document->fresh(['lines']);
    }

    private function uploadXml(string $xml, string $name = 'factura.xml'): SupplierDocument
    {
        return $this->uploadDocument($name, $xml);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function confirmPayload(SupplierDocument $document, array $overrides = []): array
    {
        $payload = [
            'supplier_id' => $document->supplier_id ?? $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'document_number' => $document->document_number,
            'purchased_at' => $document->purchased_at?->toDateString() ?? '2026-12-15',
            'notes' => '',
            'receive' => false,
            'items' => $document->lines()->get()->map(fn ($line): array => [
                'id' => $line->id,
                'product_id' => $line->product_id,
                'quantity' => (string) $line->quantity,
                'unit_cost' => (string) $line->unit_cost,
                'tax_rate' => (string) ($line->tax_rate ?? 0),
                'tax_included' => (bool) $line->tax_included,
                'ignored' => false,
            ])->all(),
        ];

        return array_replace($payload, $overrides);
    }

    /**
     * @param  array<int, array{code: string, description: string, qty: int|float, price: int|float, tax: float}>|null  $lines
     * @return array<string, mixed>
     */
    private function cfdi(array $overrides = []): string
    {
        return $this->buildCfdi(array_replace([
            'lines' => [
                [
                    'code' => 'CAF-001',
                    'description' => 'Café molido 500g',
                    'qty' => 2,
                    'price' => 100,
                    'tax' => 0.16,
                ],
            ],
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function buildCfdi(array $data): string
    {
        $lines = $data['lines'];
        $serie = $data['serie'] ?? 'F';
        $folio = $data['folio'] ?? '123';
        $rfc = $data['rfc'] ?? 'AAA010101AAA';
        $supplierName = $data['supplier_name'] ?? 'Proveedor Prueba SA';
        $fecha = $data['fecha'] ?? '2026-12-15T10:30:00';
        $moneda = $data['moneda'] ?? 'MXN';

        $subtotal = 0.0;
        $taxTotal = 0.0;
        $concepts = '';

        foreach ($lines as $line) {
            $lineTotal = $line['qty'] * $line['price'];
            $lineTax = $lineTotal * $line['tax'];
            $subtotal += $lineTotal;
            $taxTotal += $lineTax;

            $description = htmlspecialchars($line['description'], ENT_QUOTES | ENT_XML1, 'UTF-8');
            $code = htmlspecialchars($line['code'], ENT_QUOTES | ENT_XML1, 'UTF-8');
            $tasa = number_format($line['tax'], 6, '.', '');
            $lineTaxFormatted = number_format($lineTax, 2, '.', '');
            $lineTotalFormatted = number_format($lineTotal, 2, '.', '');

            $concepts .= <<<XML
        <cfdi:Concepto ClaveProdServ="01010101" NoIdentificacion="{$code}" Cantidad="{$line['qty']}" ClaveUnidad="H87" Unidad="Pieza" Descripcion="{$description}" ValorUnitario="{$line['price']}" Importe="{$lineTotalFormatted}" ObjetoImp="02">
          <cfdi:Impuestos>
            <cfdi:Traslados>
              <cfdi:Traslado Base="{$lineTotalFormatted}" Impuesto="002" TipoFactor="Tasa" TasaOCuota="{$tasa}" Importe="{$lineTaxFormatted}"/>
            </cfdi:Traslados>
          </cfdi:Impuestos>
        </cfdi:Concepto>
XML;
        }

        $subtotalFormatted = number_format($subtotal, 2, '.', '');
        $taxTotalFormatted = number_format($taxTotal, 2, '.', '');
        $totalFormatted = number_format($subtotal + $taxTotal, 2, '.', '');
        $uuid = $data['uuid'] ?? 'UUID-CFDI-123';

        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<cfdi:Comprobante xmlns:cfdi="http://www.sat.gob.mx/cfd/4" Version="4.0" Serie="{$serie}" Folio="{$folio}" Fecha="{$fecha}" Moneda="{$moneda}" SubTotal="{$subtotalFormatted}" Total="{$totalFormatted}" TipoDeComprobante="I" MetodoPago="PUE" FormaPago="01" LugarExpedicion="06600">
  <cfdi:Emisor Rfc="{$rfc}" Nombre="{$supplierName}" RegimenFiscal="601"/>
  <cfdi:Conceptos>
{$concepts}
  </cfdi:Conceptos>
  <cfdi:Impuestos TotalImpuestosTrasladados="{$taxTotalFormatted}">
    <cfdi:Traslados>
      <cfdi:Traslado Base="{$subtotalFormatted}" Impuesto="002" TipoFactor="Tasa" TasaOCuota="0.160000" Importe="{$taxTotalFormatted}"/>
    </cfdi:Traslados>
  </cfdi:Impuestos>
  <cfdi:Complemento>
    <tfd:TimbreFiscalDigital xmlns:tfd="http://www.sat.gob.mx/TimbreFiscalDigital" Version="1.1" UUID="{$uuid}"/>
  </cfdi:Complemento>
</cfdi:Comprobante>
XML;
    }
}
