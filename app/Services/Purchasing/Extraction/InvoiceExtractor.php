<?php

namespace App\Services\Purchasing\Extraction;

use App\Models\SupplierDocument;

interface InvoiceExtractor
{
    public function name(): string;

    public function supports(SupplierDocument $document): bool;

    public function extract(SupplierDocument $document): ExtractedInvoice;
}
