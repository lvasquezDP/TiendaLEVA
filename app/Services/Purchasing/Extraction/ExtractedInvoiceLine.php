<?php

namespace App\Services\Purchasing\Extraction;

final readonly class ExtractedInvoiceLine
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public int $lineNumber,
        public ?string $code,
        public ?string $description,
        public float $quantity,
        public float $unitCost,
        public float $taxRate,
        public bool $taxIncluded = false,
        public array $raw = [],
    ) {}
}
