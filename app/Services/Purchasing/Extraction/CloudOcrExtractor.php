<?php

namespace App\Services\Purchasing\Extraction;

use App\Enums\SupplierDocumentSource;
use App\Models\SupplierDocument;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Lector OCR en la nube con Google Cloud Vision (DOCUMENT_TEXT_DETECTION).
 * Se habilita con PURCHASING_CLOUD_OCR_ENABLED=true y su API key.
 */
class CloudOcrExtractor implements InvoiceExtractor
{
    public function __construct(private readonly OcrInvoiceTextParser $parser) {}

    public function name(): string
    {
        return 'cloud_ocr';
    }

    public function supports(SupplierDocument $document): bool
    {
        return in_array($document->source, [SupplierDocumentSource::Pdf, SupplierDocumentSource::Image], true);
    }

    public function extract(SupplierDocument $document): ExtractedInvoice
    {
        $apiKey = trim((string) config('purchasing.cloud_ocr.api_key', ''));

        if ($apiKey === '') {
            throw new RuntimeException(
                'El OCR en la nube no está configurado. Define PURCHASING_CLOUD_OCR_API_KEY o desactiva PURCHASING_CLOUD_OCR_ENABLED.'
            );
        }

        $disk = Storage::disk((string) config('purchasing.disk', 'local'));
        $contents = $disk->get($document->file_path);

        if (! is_string($contents) || $contents === '') {
            throw new RuntimeException('No se pudo leer el archivo de la factura.');
        }

        $endpoint = rtrim((string) config('purchasing.cloud_ocr.endpoint', 'https://vision.googleapis.com/v1/images:annotate'), '/');
        $timeout = max(10, (int) config('purchasing.cloud_ocr.timeout', 60));
        $url = $endpoint.'?key='.urlencode($apiKey);

        try {
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->post($url, [
                    'requests' => [[
                        'image' => ['content' => base64_encode($contents)],
                        'features' => [['type' => 'DOCUMENT_TEXT_DETECTION']],
                    ]],
                ]);
        } catch (ConnectionException) {
            throw new RuntimeException('No se pudo conectar con el OCR en la nube. Revisa la conexión e inténtalo de nuevo.');
        } catch (Throwable $exception) {
            throw new RuntimeException('Error al llamar al OCR en la nube: '.$exception->getMessage());
        }

        if (! $response->successful()) {
            throw new RuntimeException('El OCR en la nube respondió con error (HTTP '.$response->status().').');
        }

        $payload = $response->json();
        $text = data_get($payload, 'responses.0.fullTextAnnotation.text')
            ?? data_get($payload, 'responses.0.textAnnotations.0.description');

        if (! is_string($text) || trim($text) === '') {
            throw new RuntimeException('El OCR en la nube no devolvió texto del documento.');
        }

        return $this->parser->parse(trim($text), 'cloud_ocr');
    }
}
