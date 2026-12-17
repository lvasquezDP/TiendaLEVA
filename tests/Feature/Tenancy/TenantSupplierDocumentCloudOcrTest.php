<?php

namespace Tests\Feature\Tenancy;

use App\Enums\SupplierDocumentStatus;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierDocument;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TenantSupplierDocumentCloudOcrTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private User $owner;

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

    public function test_cloud_ocr_extractor_uses_google_vision_and_parses_text(): void
    {
        config([
            'purchasing.extractors.tesseract.enabled' => false,
            'purchasing.extractors.cloud_ocr.enabled' => true,
            'purchasing.cloud_ocr.api_key' => 'test-cloud-key',
            'purchasing.cloud_ocr.endpoint' => 'https://vision.test/v1/images:annotate',
        ]);

        Http::fake([
            'https://vision.test/*' => Http::response([
                'responses' => [[
                    'fullTextAnnotation' => ['text' => $this->ticketText()],
                ]],
            ], 200),
        ]);

        $document = $this->uploadDocument('ticket.png', 'imagen-falsa');

        $this->assertSame(SupplierDocumentStatus::Review, $document->status);
        $this->assertSame('cloud_ocr', $document->extracted_data['meta']['extractor']);
        $this->assertSame($this->supplier->id, $document->supplier_id);
        $this->assertSame('F-900', $document->document_number);
        $this->assertEquals(232, $document->extracted_data['total']);

        $line = $document->lines->firstOrFail();
        $this->assertSame('CAF-001', $line->code);
        $this->assertSame($this->product->id, $line->product_id);
        $this->assertSame('sku', $line->match_type);

        Http::assertSent(function (Request $request): bool {
            return str_starts_with($request->url(), 'https://vision.test/v1/images:annotate?key=test-cloud-key')
                && $request['requests'][0]['features'][0]['type'] === 'DOCUMENT_TEXT_DETECTION'
                && $request['requests'][0]['image']['content'] === base64_encode('imagen-falsa');
        });
    }

    public function test_ai_vision_extractor_sends_image_to_openai_compatible_endpoint(): void
    {
        config([
            'purchasing.extractors.tesseract.enabled' => false,
            'purchasing.extractors.ai_vision.enabled' => true,
            'purchasing.ai_vision.api_key' => 'test-ai-key',
            'purchasing.ai_vision.base_url' => 'https://ai.test/v1',
            'purchasing.ai_vision.model' => 'vision-test',
        ]);

        Http::fake([
            'https://ai.test/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => ['content' => $this->ticketText()],
                ]],
            ], 200),
        ]);

        $document = $this->uploadDocument('ticket.png', 'imagen-falsa');

        $this->assertSame(SupplierDocumentStatus::Review, $document->status);
        $this->assertSame('ai_vision', $document->extracted_data['meta']['extractor']);
        $this->assertSame($this->supplier->id, $document->supplier_id);
        $this->assertSame('F-900', $document->document_number);
        $this->assertSame(1, $document->lines->count());
        $this->assertSame($this->product->id, $document->lines->firstOrFail()->product_id);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://ai.test/v1/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer test-ai-key')
                && $request['model'] === 'vision-test'
                && $request['messages'][0]['content'][1]['type'] === 'image_url'
                && str_starts_with(
                    $request['messages'][0]['content'][1]['image_url']['url'],
                    'data:image/png;base64,'
                );
        });
    }

    public function test_ai_vision_extractor_sends_pdf_as_file_part(): void
    {
        config([
            'purchasing.extractors.tesseract.enabled' => false,
            'purchasing.extractors.ai_vision.enabled' => true,
            'purchasing.ai_vision.api_key' => 'test-ai-key',
            'purchasing.ai_vision.base_url' => 'https://ai.test/v1',
            'purchasing.ai_vision.model' => 'vision-test',
        ]);

        Http::fake([
            'https://ai.test/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => ['content' => $this->ticketText()],
                ]],
            ], 200),
        ]);

        $document = $this->uploadDocument('factura.pdf', '%PDF-1.4 falso');

        $this->assertSame(SupplierDocumentStatus::Review, $document->status);
        $this->assertSame('ai_vision', $document->extracted_data['meta']['extractor']);
        $this->assertSame('F-900', $document->document_number);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://ai.test/v1/chat/completions'
                && $request['messages'][0]['content'][1]['type'] === 'file'
                && $request['messages'][0]['content'][1]['file']['filename'] === 'factura.pdf'
                && str_starts_with(
                    $request['messages'][0]['content'][1]['file']['file_data'],
                    'data:application/pdf;base64,'
                );
        });
    }

    public function test_cloud_ocr_without_api_key_marks_document_as_failed(): void
    {
        config([
            'purchasing.extractors.tesseract.enabled' => false,
            'purchasing.extractors.cloud_ocr.enabled' => true,
            'purchasing.cloud_ocr.api_key' => '',
        ]);

        Http::fake();

        $document = $this->uploadDocument('ticket.png', 'imagen-falsa');

        $this->assertSame(SupplierDocumentStatus::Failed, $document->status);
        $this->assertStringContainsString('PURCHASING_CLOUD_OCR_API_KEY', (string) $document->error_message);
        Http::assertNothingSent();
    }

    private function ticketText(): string
    {
        return implode("\n", [
            'PROVEEDOR PRUEBA SA',
            'RFC: AAA010101AAA',
            'Factura: F-900',
            'Fecha: 18/12/2026',
            'Moneda: MXN',
            'CAF-001 Café molido 500g 2 $100.00 $200.00',
            'Subtotal $200.00',
            'IVA 16% $32.00',
            'Total $232.00',
        ]);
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
}
