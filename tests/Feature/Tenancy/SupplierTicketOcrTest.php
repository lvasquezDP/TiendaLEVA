<?php

namespace Tests\Feature\Tenancy;

use App\Enums\SupplierDocumentStatus;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Stock;
use App\Models\Supplier;
use App\Models\SupplierDocument;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Purchasing\Extraction\Ocr\ImagePreprocessor;
use App\Services\Purchasing\Extraction\Ocr\ProcessResult;
use App\Services\Purchasing\Extraction\Ocr\ProcessRunner;
use App\Services\Purchasing\Extraction\SupplierTicketTextParser;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeOcrProcessRunner;
use Tests\TestCase;

class SupplierTicketOcrTest extends TestCase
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
            'name' => 'LALA',
            'document' => null,
            'is_active' => true,
        ]);

        $this->product = $this->tenant->products()->create([
            'name' => 'Leche Lala Entera 1Gal',
            'sku' => 'LEC-001',
            'barcode' => '012295',
            'unit' => 'unit',
            'price' => 130,
            'cost' => 100,
            'tax_id' => $tax->id,
            'track_stock' => true,
            'is_active' => true,
        ]);

        $this->actingAs($this->owner);
        $this->withHeader('X-Tenant', $this->tenant->slug);
    }

    public function test_it_parses_code_row_ticket_like_lala_with_pen_noise(): void
    {
        $invoice = app(SupplierTicketTextParser::class)->parse($this->lalaTicketText(), 'tesseract');

        $this->assertNotNull($invoice);
        $this->assertSame('LALA', $invoice->supplierName);
        $this->assertNull($invoice->supplierDocument);
        $this->assertNull($invoice->documentNumber);
        $this->assertSame('2026-12-08', $invoice->purchasedAt);
        $this->assertSame('MXN', $invoice->currency);
        $this->assertSame('code_rows', $invoice->meta['ticket_layout']);
        $this->assertSame('ticket', $invoice->meta['document_type']);
        $this->assertCount(5, $invoice->lines);
        $this->assertSame('012295', $invoice->lines[0]->code);
        $this->assertSame('Leche Past Lala Entera 1Gal Pl', $invoice->lines[0]->description);
        $this->assertEquals(1, $invoice->lines[0]->quantity);
        $this->assertEquals(101.50, $invoice->lines[0]->unitCost);
        $this->assertSame('017765', $invoice->lines[1]->code);
        $this->assertEquals(2, $invoice->lines[1]->quantity);
        $this->assertEquals(52.20, $invoice->lines[1]->unitCost);
        $this->assertSame('013455', $invoice->lines[2]->code);
        $this->assertEquals(12, $invoice->lines[2]->quantity);
        $this->assertEquals(20.70, $invoice->lines[2]->unitCost);
        $this->assertSame('023898', $invoice->lines[3]->code);
        $this->assertEquals(3, $invoice->lines[3]->quantity);
        $this->assertEquals(22.40, $invoice->lines[3]->unitCost);
        $this->assertSame('024019', $invoice->lines[4]->code);
        $this->assertEquals(3, $invoice->lines[4]->quantity);
        $this->assertEquals(32.00, $invoice->lines[4]->unitCost);
        $this->assertEquals(617.50, $invoice->subtotal);
        $this->assertEquals(0.0, $invoice->taxTotal);
        $this->assertEquals(617.50, $invoice->total);
        $this->assertEquals(0.0, $invoice->lines[0]->taxRate);
        $this->assertFalse($invoice->lines[0]->taxIncluded);
    }

    public function test_it_parses_price_cant_total_ticket_like_dizory_with_spanish_date(): void
    {
        $invoice = app(SupplierTicketTextParser::class)->parse($this->dizoryTicketText(), 'tesseract');

        $this->assertNotNull($invoice);
        $this->assertSame('DISTRIBUIDORA DEMO', $invoice->supplierName);
        $this->assertNull($invoice->documentNumber);
        $this->assertSame('2026-12-14', $invoice->purchasedAt);
        $this->assertSame('dizory', $invoice->meta['ticket_layout']);
        $this->assertCount(4, $invoice->lines);
        $this->assertSame('SKYY APPLETINI 275 ML', $invoice->lines[0]->description);
        $this->assertSame('SKYY BLUE 275 ML', $invoice->lines[1]->description);
        $this->assertSame('SKYY ON THE BEACH 275 ML', $invoice->lines[2]->description);
        $this->assertSame('VUALA CHOCOLATE TIRA 6PZS', $invoice->lines[3]->description);
        $this->assertEquals(2, $invoice->lines[0]->quantity);
        $this->assertEquals(25.08, $invoice->lines[0]->unitCost);
        $this->assertEquals(1, $invoice->lines[3]->quantity);
        $this->assertEquals(97.00, $invoice->lines[3]->unitCost);
        $this->assertEquals(226.70, $invoice->subtotal);
        $this->assertEquals(20.75, $invoice->taxTotal);
        $this->assertEquals(247.46, $invoice->total);
        $this->assertEquals(9.15, $invoice->lines[0]->taxRate);
        $this->assertTrue($invoice->lines[0]->taxIncluded);
    }

    public function test_it_parses_order_ticket_with_code_and_subtotal_lines_like_pedigree(): void
    {
        $invoice = app(SupplierTicketTextParser::class)->parse($this->pedigreeTicketText(), 'tesseract');

        $this->assertNotNull($invoice);
        $this->assertSame('Proveedor no identificado', $invoice->supplierName);
        $this->assertSame('54512092026120613', $invoice->documentNumber);
        $this->assertSame('2026-12-10', $invoice->purchasedAt);
        $this->assertSame('pedigree', $invoice->meta['ticket_layout']);
        $this->assertCount(3, $invoice->lines);
        $this->assertSame('5914', $invoice->lines[0]->code);
        $this->assertSame('PEDIGREE AD PURPOSE POLLO 24/10', $invoice->lines[0]->description);
        $this->assertEquals(3, $invoice->lines[0]->quantity);
        $this->assertEquals(10.50, $invoice->lines[0]->unitCost);
        $this->assertSame('5919', $invoice->lines[1]->code);
        $this->assertSame('5921', $invoice->lines[2]->code);
        $this->assertEquals(4, $invoice->lines[2]->quantity);
        $this->assertEquals(10.50, $invoice->lines[2]->unitCost);
        $this->assertEquals(90.50, $invoice->subtotal);
        $this->assertEquals(14.47, $invoice->taxTotal);
        $this->assertEquals(104.97, $invoice->total);
        $this->assertEquals(15.99, $invoice->lines[0]->taxRate);
        $this->assertTrue($invoice->lines[0]->taxIncluded);
    }

    public function test_it_parses_distributor_ticket_without_tax_breakdown_like_legil(): void
    {
        $invoice = app(SupplierTicketTextParser::class)->parse($this->legilTicketText(), 'tesseract');

        $this->assertNotNull($invoice);
        $this->assertSame('Distribuciones DEMO', $invoice->supplierName);
        $this->assertNull($invoice->documentNumber);
        $this->assertSame('2026-12-04', $invoice->purchasedAt);
        $this->assertSame('legil', $invoice->meta['ticket_layout']);
        $this->assertCount(4, $invoice->lines);
        $this->assertSame('Faritos20CD', $invoice->lines[0]->description);
        $this->assertEquals(5, $invoice->lines[0]->quantity);
        $this->assertEquals(46.20, $invoice->lines[0]->unitCost);
        $this->assertEquals(1, $invoice->lines[1]->quantity);
        $this->assertEquals(96.00, $invoice->lines[1]->unitCost);
        $this->assertEquals(1, $invoice->lines[2]->quantity);
        $this->assertEquals(93.00, $invoice->lines[2]->unitCost);
        $this->assertEquals(2, $invoice->lines[3]->quantity);
        $this->assertEquals(94.50, $invoice->lines[3]->unitCost);
        $this->assertEquals(609.00, $invoice->subtotal);
        $this->assertEquals(0.0, $invoice->taxTotal);
        $this->assertEquals(635.30, $invoice->total);
        $this->assertFalse($invoice->lines[0]->taxIncluded);
    }

    public function test_uploading_ticket_photo_with_psm_retry_merges_lines_and_matches_supplier_by_name(): void
    {
        $primary = str_replace('1 012295 1 101.50 101.50', '1 012295 1 | GAMA', $this->lalaTicketText());
        $retry = $this->lalaTicketText();

        $fake = $this->fakeOcr(function (array $command) use ($primary, $retry): ProcessResult {
            if (basename($command[0]) !== 'tesseract') {
                return new ProcessResult(false, 1, '', 'Comando inesperado');
            }

            if (in_array('4', $command, true)) {
                return new ProcessResult(true, 0, $retry);
            }

            return new ProcessResult(true, 0, $primary);
        });

        $document = $this->uploadDocument('ticket.jpg', 'foto-falsa');

        $this->assertSame(SupplierDocumentStatus::Review, $document->status);
        $this->assertSame($this->supplier->id, $document->supplier_id);
        $this->assertSame('2026-12-08', $document->purchased_at?->toDateString());
        $this->assertSame('MXN', $document->currency);
        $this->assertEquals(617.50, $document->extracted_data['total']);
        $this->assertSame('code_rows', $document->extracted_data['meta']['ticket_layout']);
        $this->assertSame('ticket', $document->extracted_data['meta']['document_type']);
        $this->assertCount(5, $document->lines);

        $firstLine = $document->lines->firstWhere('code', '012295');
        $this->assertNotNull($firstLine);
        $this->assertSame($this->product->id, $firstLine->product_id);
        $this->assertSame('barcode', $firstLine->match_type);

        $this->assertCount(2, $fake->commands);
        $this->assertContains('--psm', $fake->commands[0]);
        $this->assertContains('6', $fake->commands[0]);
        $this->assertContains('4', $fake->commands[1]);
    }

    public function test_confirming_ticket_with_only_matched_line_creates_purchase_and_receives_stock(): void
    {
        $this->fakeOcr(fn (array $command): ProcessResult => new ProcessResult(true, 0, $this->lalaTicketText()));

        $document = $this->uploadDocument('ticket.png', 'imagen-falsa');

        $this->assertSame(SupplierDocumentStatus::Review, $document->status);
        $this->assertSame($this->supplier->id, $document->supplier_id);

        $items = $document->lines->map(function ($line) use ($document): array {
            $isFirst = $line->id === $document->lines->first()->id;

            return [
                'id' => $line->id,
                'product_id' => $isFirst ? $this->product->id : null,
                'quantity' => (string) $line->quantity,
                'unit_cost' => (string) $line->unit_cost,
                'tax_rate' => (string) ($line->tax_rate ?? 0),
                'tax_included' => (bool) $line->tax_included,
                'ignored' => ! $isFirst,
            ];
        })->all();

        $this->post(route('tenant.supplier-documents.confirm', $document), [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'document_number' => '',
            'purchased_at' => '2026-12-08',
            'notes' => 'Ticket preventa',
            'receive' => true,
            'items' => $items,
        ])->assertRedirect(route('tenant.purchases.show', Purchase::query()->firstOrFail()));

        $purchase = Purchase::query()->with('items')->firstOrFail();

        $this->assertSame('2026-12-08', $purchase->purchased_at->toDateString());
        $this->assertEquals(101.50, (float) $purchase->subtotal);
        $this->assertEquals(0.0, (float) $purchase->tax_total);
        $this->assertEquals(101.50, (float) $purchase->total);
        $this->assertCount(1, $purchase->items);

        $stock = Stock::query()
            ->where('tenant_id', $this->tenant->id)
            ->where('product_id', $this->product->id)
            ->where('warehouse_id', $this->warehouse->id)
            ->firstOrFail();

        $this->assertEquals(1, (float) $stock->quantity);
        $this->assertDatabaseHas('stock_movements', [
            'tenant_id' => $this->tenant->id,
            'product_id' => $this->product->id,
            'type' => 'purchase',
            'quantity' => 1,
        ]);
    }

    public function test_image_preprocessor_handles_invalid_and_valid_images(): void
    {
        $preprocessor = app(ImagePreprocessor::class);

        $invalid = tempnam(sys_get_temp_dir(), 'ocr-invalid-');
        file_put_contents($invalid, 'no es una imagen');
        $this->assertFalse($preprocessor->prepare($invalid));
        $this->assertSame('no es una imagen', file_get_contents($invalid));
        @unlink($invalid);

        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD no está disponible.');
        }

        $path = tempnam(sys_get_temp_dir(), 'ocr-valid-').'.png';
        $image = imagecreatetruecolor(300, 500);
        $dark = imagecolorallocate($image, 20, 20, 20);
        imagefilledrectangle($image, 0, 0, 299, 499, $dark);
        $paper = imagecolorallocate($image, 240, 240, 240);
        imagefilledrectangle($image, 80, 20, 220, 480, $paper);
        $blue = imagecolorallocate($image, 20, 30, 90);
        imagefilledrectangle($image, 90, 100, 100, 140, $blue);
        imagepng($image, $path);
        imagedestroy($image);

        $this->assertTrue($preprocessor->prepare($path));
        $size = getimagesize($path);
        $this->assertIsArray($size);
        $this->assertSame('image/png', $size['mime']);
        @unlink($path);
    }

    private function fakeOcr(callable $handler): FakeOcrProcessRunner
    {
        $fake = new FakeOcrProcessRunner($handler);
        $this->app->instance(ProcessRunner::class, $fake);

        return $fake;
    }

    private function uploadDocument(string $name, string $contents): SupplierDocument
    {
        $response = $this->post(route('tenant.supplier-documents.store'), [
            'file' => UploadedFile::fake()->createWithContent($name, $contents),
        ]);

        $document = SupplierDocument::query()
            ->withoutGlobalScope('tenant')
            ->latest('id')
            ->firstOrFail();

        $response->assertRedirect(route('tenant.supplier-documents.show', $document));

        return $document->fresh(['lines']);
    }

    private function lalaTicketText(): string
    {
        return implode("\n", [
            'REVENTA',
            'Comercializadora de Lacteos y Derivados, S.A. de C.V.',
            'Ruta Preventa #3639',
            'Fecha de Pedido: 08/12/2026',
            'Folio: #',
            'Fecha Impresion: 08/12/2026 14:36:08',
            'DESCRIPCION',
            'NO. CLAVE CANT PRECIO IMPORTE',
            'Leche Past Lala Entera 1Gal Pl',
            '1 012295 1 101.50 101.50',
            'Leche Past Lala Entera 1.8Lt Pl',
            '2 017765 2 52.20 104.40',
            'PLacteo UHT Nutri Entera 1Lt Slim',
            '3 013455 12 20.70 248.40',
            'Queso Americano Nutri 140 gr 8 Reb Imi',
            'ta',
            '4 023898 347% 22.40 67.20',
            'Jamon Americano Nutri Deli 250gr',
            '5 024019 3 , 32.00 96.00',
            'Subtotal $617.50',
            'Descuento $0.00',
            'IVA $0.00',
            'TOTAL A PAGAR $617.50',
        ]);
    }

    private function dizoryTicketText(): string
    {
        return implode("\n", [
            'DISTRIBUIDORA DEMO',
            'FECHA:14 DE DICIEMBRE DE 2026, 9:52 A.M.',
            'ID PEDIDO: 0',
            'CLIENTE: PLASTICOS Y ABARROTES',
            'RFC: PLAS',
            'RUTA: TOLU 2 05',
            'DETALLE:',
            'PRODUCTO PRECIO (CANTIDAD) TOTAL',
            'SKYY APPLETINI 275 ML (PROMOCION',
            'APLICADA)',
            '$25.08, CANT: 2, TOTAL: $50.15',
            'SKYY BLUE 275 ML (PROMOCION APLI',
            'CADA)',
            '$25.08, CANT: 2, TOTAL: $50.15',
            'SKYY ON THE BEACH 275 ML (PROMOC',
            'ION APLICADA)',
            '$25.08, CANT: 2, TOTAL: $50.15',
            'VUALA CHOCOLATE TIRA 6PZS',
            '$97.00, CANT: 1, TOTAL: $97.00',
            'SUBTOTAL: $226.70',
            'IEPS: $0.00',
            'IVA: $20.75',
            'TOTAL: $247.46',
            'NOMBRE Y FIRMA',
        ]);
    }

    private function pedigreeTicketText(): string
    {
        return implode("\n", [
            'ORDEN DE VENTA',
            'TOL Acceso III.52.18',
            'Responsable:',
            'PLASTICOS Y ABARROTE',
            'Razón Social:',
            '0501386 PLASTICOS Y ABARROTES',
            'Ord No: 54512092026120613',
            'Fecha: 10/12/2026',
            'Prod Descripcion',
            'Cant. Precio Desc. SubTot',
            '5914 PEDIGREE AD PURPOSE POLLO 24/10',
            '3 10.50 0 31.49',
            '5919 PEDIGREE AD PURPOSE CORDERO 24/10',
            '3 10.50 0 31.49',
            '5921 PEDIGREE AD PURPOSE RES 24/100G',
            '4 10.50 0 41.99',
            'PIEZAS : 10',
            'DESCUENTOS : 0',
            'IVA : 14.47',
            'SUBTOTAL : 90.50',
            'TOTAL : 104.97',
            'TOTAL A PAGAR : 104.97',
            '*No es comprobante fiscal*',
        ]);
    }

    private function legilTicketText(): string
    {
        return implode("\n", [
            'DISTRIBUIDOR AUTORIZADO DE DEMO',
            'Distribuciones DEMO',
            'Tel:',
            'VENTA CONTADO 49 82519',
            'Fecha: 04/12/2026 Hora: 14:21',
            'Lo atiende: R9 MARCO DEMO',
            'Cliente: CLIENTE DEMO SA',
            'Dir: PARQUE OCOTAL 303',
            'Cant Descripcion Tot',
            '5 Faritos20CD 231',
            '.65',
            '1 MlbKtk20CD 96',
            '.22',
            '1 MlbRcp20CD 93',
            '.29',
            '2 MlbRed20CD 189',
            '.10',
            'Desglose de distribución 25.02',
            'Total 635.30',
            'Total cajetillas',
            '9',
            '¡GRACIAS POR SU COMPRA!',
            'TICKET SIN VALOR FISCAL',
        ]);
    }
}
