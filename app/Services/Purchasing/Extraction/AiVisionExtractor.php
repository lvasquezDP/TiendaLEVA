<?php

namespace App\Services\Purchasing\Extraction;

use App\Enums\SupplierDocumentSource;
use App\Models\SupplierDocument;
use RuntimeException;

/**
 * Lector con IA multimodal (OpenAI / Claude / Gemini). Pendiente de integrar.
 */
class AiVisionExtractor implements InvoiceExtractor
{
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
        throw new RuntimeException('La lectura con IA multimodal todavía no está habilitada.');
    }
}
