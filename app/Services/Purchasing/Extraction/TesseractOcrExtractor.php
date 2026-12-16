<?php

namespace App\Services\Purchasing\Extraction;

use App\Enums\SupplierDocumentSource;
use App\Models\SupplierDocument;
use RuntimeException;

/**
 * Lector local de PDF/fotos con Tesseract + pdftotext/pdftoppm (Tanda 1B).
 * Queda registrado en config/purchasing.php pero deshabilitado por ahora.
 */
class TesseractOcrExtractor implements InvoiceExtractor
{
    public function name(): string
    {
        return 'tesseract';
    }

    public function supports(SupplierDocument $document): bool
    {
        return in_array($document->source, [SupplierDocumentSource::Pdf, SupplierDocumentSource::Image], true);
    }

    public function extract(SupplierDocument $document): ExtractedInvoice
    {
        throw new RuntimeException(
            'La lectura de PDF y fotos con Tesseract todavía no está habilitada. Por ahora importa el XML CFDI.'
        );
    }
}
