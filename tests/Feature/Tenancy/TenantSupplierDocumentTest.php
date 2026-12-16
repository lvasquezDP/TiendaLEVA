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
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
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

    public function test_upload_rejects_non_xml_files(): void
    {
        $this->post(route('tenant.supplier-documents.store'), [
            'file' => UploadedFile::fake()->createWithContent('factura.pdf', '%PDF-1.4 contenido'),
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

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function uploadXml(string $xml, string $name = 'factura.xml'): SupplierDocument
    {
        $response = $this->post(route('tenant.supplier-documents.store'), [
            'file' => UploadedFile::fake()->createWithContent($name, $xml),
        ]);

        $document = SupplierDocument::query()
            ->withoutGlobalScope('tenant')
            ->latest('id')
            ->firstOrFail();

        $response->assertRedirect(route('tenant.supplier-documents.show', $document));

        return $document->fresh(['lines']);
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
