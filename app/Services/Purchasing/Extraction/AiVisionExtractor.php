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
 * Lector con IA multimodal compatible con la API de Chat Completions de OpenAI
 * (y proveedores compatibles). Se habilita con PURCHASING_AI_VISION_ENABLED=true
 * y su API key; el modelo y la URL base son configurables.
 */
class AiVisionExtractor implements InvoiceExtractor
{
    public function __construct(private readonly OcrInvoiceTextParser $parser) {}

    public function name(): string
    {
        return 'ai_vision';
    }

    public function supports(SupplierDocument $document): bool
    {
        return in_array($document->source, [SupplierDocumentSource::Pdf, SupplierDocumentSource::Image], true);
    }

    public function extract(SupplierDocument $document): ExtractedInvoice
    {
        $apiKey = trim((string) config('purchasing.ai_vision.api_key', ''));

        if ($apiKey === '') {
            throw new RuntimeException(
                'La lectura con IA multimodal no está configurada. Define PURCHASING_AI_VISION_API_KEY o desactiva PURCHASING_AI_VISION_ENABLED.'
            );
        }

        $disk = Storage::disk((string) config('purchasing.disk', 'local'));
        $contents = $disk->get($document->file_path);

        if (! is_string($contents) || $contents === '') {
            throw new RuntimeException('No se pudo leer el archivo de la factura.');
        }

        $mimeType = $this->mimeType($document);
        $base64 = base64_encode($contents);
        $dataUri = 'data:'.$mimeType.';base64,'.$base64;
        $filePart = $document->source === SupplierDocumentSource::Pdf
            ? [
                'type' => 'file',
                'file' => [
                    'filename' => $document->original_name,
                    'file_data' => $dataUri,
                ],
            ]
            : [
                'type' => 'image_url',
                'image_url' => ['url' => $dataUri],
            ];

        $baseUrl = rtrim((string) config('purchasing.ai_vision.base_url', 'https://api.openai.com/v1'), '/');
        $model = (string) config('purchasing.ai_vision.model', 'gpt-4o-mini');
        $timeout = max(10, (int) config('purchasing.ai_vision.timeout', 120));

        $prompt = 'Transcribe únicamente el texto visible de esta factura o ticket, conservando un renglón por línea. '
            .'Incluye RFC, proveedor, folio, fecha, moneda, cada concepto con cantidad, descripción, precio unitario e importe, '
            .'subtotal, IVA/impuestos y total. No agregues explicaciones ni formato Markdown.';

        try {
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->withToken($apiKey)
                ->post($baseUrl.'/chat/completions', [
                    'model' => $model,
                    'temperature' => 0,
                    'messages' => [[
                        'role' => 'user',
                        'content' => [
                            ['type' => 'text', 'text' => $prompt],
                            $filePart,
                        ],
                    ]],
                ]);
        } catch (ConnectionException) {
            throw new RuntimeException('No se pudo conectar con la IA multimodal. Revisa la conexión e inténtalo de nuevo.');
        } catch (Throwable $exception) {
            throw new RuntimeException('Error al llamar a la IA multimodal: '.$exception->getMessage());
        }

        if (! $response->successful()) {
            throw new RuntimeException('La IA multimodal respondió con error (HTTP '.$response->status().').');
        }

        $content = data_get($response->json(), 'choices.0.message.content');
        $text = is_string($content)
            ? $content
            : (string) data_get($content, '0.text', '');

        if (trim($text) === '') {
            throw new RuntimeException('La IA multimodal no devolvió texto del documento.');
        }

        return $this->parser->parse(trim($text), 'ai_vision');
    }

    private function mimeType(SupplierDocument $document): string
    {
        if ($document->source === SupplierDocumentSource::Pdf) {
            return 'application/pdf';
        }

        $extension = strtolower(pathinfo($document->original_name, PATHINFO_EXTENSION));

        return match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'png' => 'image/png',
            default => $document->mime_type ?: 'image/png',
        };
    }
}
