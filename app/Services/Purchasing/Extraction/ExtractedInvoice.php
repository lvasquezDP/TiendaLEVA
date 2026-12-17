<?php

namespace App\Services\Purchasing\Extraction;

final readonly class ExtractedInvoice
{
    /**
     * @param  array<int, ExtractedInvoiceLine>  $lines
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public string $supplierName,
        public ?string $supplierDocument,
        public ?string $documentNumber,
        public ?string $purchasedAt,
        public ?string $currency,
        public array $lines,
        public float $subtotal,
        public float $taxTotal,
        public float $total,
        public array $meta = [],
        public ?string $rawText = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'supplier_name' => $this->supplierName,
            'supplier_document' => $this->supplierDocument,
            'document_number' => $this->documentNumber,
            'purchased_at' => $this->purchasedAt,
            'currency' => $this->currency,
            'subtotal' => round($this->subtotal, 2),
            'tax_total' => round($this->taxTotal, 2),
            'total' => round($this->total, 2),
            'meta' => $this->meta,
        ];
    }
}
