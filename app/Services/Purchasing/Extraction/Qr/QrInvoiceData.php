<?php

namespace App\Services\Purchasing\Extraction\Qr;

final readonly class QrInvoiceData
{
    public function __construct(
        public string $raw,
        public ?string $url,
        public ?string $uuid,
        public ?string $supplierDocument,
        public ?string $recipientDocument,
        public ?float $total,
        public ?string $currency,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'raw' => $this->raw,
            'url' => $this->url,
            'uuid' => $this->uuid,
            'supplier_document' => $this->supplierDocument,
            'recipient_document' => $this->recipientDocument,
            'total' => $this->total,
            'currency' => $this->currency,
        ];
    }
}
