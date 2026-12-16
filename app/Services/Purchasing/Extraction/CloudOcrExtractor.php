<?php

namespace App\Services\Purchasing\Extraction;

use App\Enums\SupplierDocumentSource;
use App\Models\SupplierDocument;
use RuntimeException;

/**
 * Lector OCR en la nube (Google Vision / AWS Textract). Pendiente de integrar.
 */
class CloudOcrExtractor implements InvoiceExtractor
{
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
        throw new RuntimeException('El OCR en la nube todavía no está habilitado.');
    }
}
