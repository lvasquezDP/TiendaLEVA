<?php

namespace App\Services\Purchasing\Extraction;

use Illuminate\Support\Str;
use RuntimeException;

class OcrInvoiceTextParser
{
    private const RFC_PATTERN = '/\b([A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3})\b/iu';

    public function __construct(private readonly SupplierTicketTextParser $ticketParser) {}

    public function parse(string $text, string $extractor = 'tesseract'): ExtractedInvoice
    {
        $ticket = $this->ticketParser->parse($text, $extractor);

        if ($ticket !== null) {
            return $ticket;
        }

        $normalized = str_replace(["\r\n", "\r", "\f"], "\n", $text);
        $lines = [];

        foreach (explode("\n", $normalized) as $rawLine) {
            $line = trim(preg_replace('/[ \t]+/u', ' ', $rawLine) ?? '');

            if ($line !== '') {
                $lines[] = $line;
            }
        }

        if ($lines === []) {
            throw new RuntimeException('El OCR no devolvió texto del documento.');
        }

        $supplierDocument = $this->extractRfc($normalized);
        $supplierName = $this->extractSupplierName($lines, $supplierDocument);
        $documentNumber = $this->extractDocumentNumber($lines);
        $purchasedAt = $this->extractDate($normalized);
        $currency = $this->extractCurrency($normalized);
        $taxRate = $this->extractTaxRate($normalized);
        $taxIncluded = (bool) preg_match('/\b(?:iva|impuestos?)\s+incluidos?\b|\bprecio\s+incluye\s+iva\b|\bincluye\s+iva\b/iu', $normalized);

        $items = $this->extractItems($lines, $taxRate, $taxIncluded);

        if ($items === []) {
            throw new RuntimeException(
                'No se detectaron líneas de productos en el documento. Revisa que la foto sea legible o intenta con un PDF más nítido.'
            );
        }

        [$subtotal, $taxTotal, $total] = $this->extractTotals($lines, $items, $taxRate, $taxIncluded);

        return new ExtractedInvoice(
            supplierName: $supplierName ?? 'Proveedor no identificado',
            supplierDocument: $supplierDocument,
            documentNumber: $documentNumber,
            purchasedAt: $purchasedAt,
            currency: $currency,
            lines: $items,
            subtotal: round($subtotal, 2),
            taxTotal: round($taxTotal, 2),
            total: round($total, 2),
            meta: [
                'extractor' => $extractor,
                'lines_detected' => count($items),
            ],
            rawText: $text,
        );
    }

    private function extractRfc(string $text): ?string
    {
        if (preg_match(self::RFC_PATTERN, $text, $matches)) {
            return Str::upper($matches[1]);
        }

        return null;
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function extractSupplierName(array $lines, ?string $supplierDocument): ?string
    {
        foreach ($lines as $line) {
            if (preg_match('/(?:proveedor|emisor|raz[oó]n\s+social)\s*[:\-]\s*(.+)$/iu', $line, $matches)) {
                $candidate = $this->cleanSupplierName($matches[1]);

                if ($candidate !== null) {
                    return $candidate;
                }
            }
        }

        if ($supplierDocument !== null) {
            foreach ($lines as $line) {
                if (! preg_match(self::RFC_PATTERN, $line, $matches, PREG_OFFSET_CAPTURE)) {
                    continue;
                }

                $before = substr($line, 0, $matches[0][1]);
                $before = preg_replace('/\b(?:rfc|emisor)\b.*$/iu', '', $before) ?? $before;
                $candidate = $this->cleanSupplierName($before);

                if ($candidate !== null) {
                    return $candidate;
                }
            }
        }

        foreach ($lines as $line) {
            $normalized = Str::lower(Str::ascii($line));

            if (preg_match('/^(?:factura|ticket|folio|fecha|hora|rfc|subtotal|total|iva|impuesto|cliente|vendedor|cajero|tel[eé]fono|direcci[oó]n|calle|colonia|ciudad|moneda|recibo|pago|efectivo|cambio|gracias|cantidad|descripci[oó]n|precio|importe)\b/u', $normalized)) {
                continue;
            }

            $candidate = $this->cleanSupplierName($line);

            if ($candidate !== null && preg_match('/[A-Za-zÁÉÍÓÚÜÑáéíóúüñ]{3,}/u', $candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function cleanSupplierName(string $value): ?string
    {
        $value = preg_replace('/\b(?:rfc|emisor)\b/iu', ' ', $value) ?? $value;
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value, " \t\n\r\0\x0B:-|");

        if ($value === '' || mb_strlen($value) < 3 || ! preg_match('/[A-Za-zÁÉÍÓÚÜÑáéíóúüñ]{2,}/u', $value)) {
            return null;
        }

        if (preg_match(self::RFC_PATTERN, $value)) {
            return null;
        }

        return mb_substr($value, 0, 160);
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function extractDocumentNumber(array $lines): ?string
    {
        $pattern = '/(?:folio|factura|ticket|documento|recibo)\s*(?:n(?:o|ro|úm|um)\.?|#)?\s*[:\-]?\s*([A-Z0-9][A-Z0-9\-\/]{1,29})\b/iu';
        $stopwords = ['de', 'del', 'electronica', 'fiscal', 'publica', 'contado', 'credito', 'venta', 'compra', 'cliente', 'proveedor'];

        foreach ($lines as $line) {
            if (! preg_match($pattern, $line, $matches)) {
                continue;
            }

            $candidate = strtoupper(trim($matches[1]));

            if (preg_match('/\d/', $candidate) || ! in_array(Str::lower(Str::ascii($candidate)), $stopwords, true)) {
                return mb_substr($candidate, 0, 80);
            }
        }

        return null;
    }

    private function extractDate(string $text): ?string
    {
        if (preg_match('/\b(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})\b/', $text, $matches)) {
            $year = (int) $matches[1];
            $month = (int) $matches[2];
            $day = (int) $matches[3];

            if (checkdate($month, $day, $year)) {
                return sprintf('%04d-%02d-%02d', $year, $month, $day);
            }
        }

        if (preg_match('/\b(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4}|\d{2})\b/', $text, $matches)) {
            $first = (int) $matches[1];
            $second = (int) $matches[2];
            $year = strlen($matches[3]) === 2 ? 2000 + (int) $matches[3] : (int) $matches[3];
            $day = $first;
            $month = $second;

            if (! checkdate($month, $day, $year)) {
                $day = $second;
                $month = $first;
            }

            if (checkdate($month, $day, $year)) {
                return sprintf('%04d-%02d-%02d', $year, $month, $day);
            }
        }

        return null;
    }

    private function extractCurrency(string $text): ?string
    {
        if (preg_match('/\b(MXN|USD|EUR|COP|GTQ)\b/iu', $text, $matches)) {
            return Str::upper($matches[1]);
        }

        return null;
    }

    private function extractTaxRate(string $text): float
    {
        if (preg_match('/\bIVA\s*(?:de\s*)?(\d{1,2}(?:[.,]\d{1,2})?)\s*%/iu', $text, $matches)) {
            return max(0.0, min(100.0, $this->parseNumber($matches[1])));
        }

        if (preg_match('/(\d{1,2}(?:[.,]\d{1,2})?)\s*%\s*(?:de\s*)?IVA\b/iu', $text, $matches)) {
            return max(0.0, min(100.0, $this->parseNumber($matches[1])));
        }

        return 0.0;
    }

    /**
     * @param  array<int, string>  $lines
     * @return array<int, ExtractedInvoiceLine>
     */
    private function extractItems(array $lines, float $taxRate, bool $taxIncluded): array
    {
        $items = [];
        $lineNumber = 1;

        foreach ($lines as $line) {
            if ($this->isHeaderOrSummaryLine($line)) {
                if ($items !== [] && $this->isTotalsBoundary($line)) {
                    break;
                }

                continue;
            }

            $parsed = $this->parseItemLine($line);

            if ($parsed === null) {
                continue;
            }

            $items[] = new ExtractedInvoiceLine(
                lineNumber: $lineNumber++,
                code: $parsed['code'],
                description: $parsed['description'],
                quantity: round($parsed['quantity'], 3),
                unitCost: round($parsed['unit_cost'], 2),
                taxRate: round($taxRate, 2),
                taxIncluded: $taxIncluded,
                raw: ['ocr_line' => $line],
            );
        }

        return $items;
    }

    /**
     * @return array{code: string|null, description: string|null, quantity: float, unit_cost: float}|null
     */
    private function parseItemLine(string $line): ?array
    {
        $line = trim(preg_replace('/^[\*•·]+\s*/u', '', $line) ?? $line);

        if ($line === '' || ! preg_match('/[A-Za-zÁÉÍÓÚÜÑáéíóúüñ]{2,}/u', $line)) {
            return null;
        }

        $quantity = null;
        $rest = $line;

        if (preg_match('/^(\d{1,4}(?:[.,]\d{1,3})?)\s*(?:x|×|pz\.?|pza\.?|pzas\.?|piezas?|unid(?:ades?)?\.?)\s+(.+)$/iu', $line, $matches)) {
            $quantity = $this->parseNumber($matches[1]);
            $rest = trim($matches[2]);
        } elseif (preg_match('/^(\d{1,4}(?:[.,]\d{1,3})?)\s+(.+)$/u', $line, $matches)) {
            $quantity = $this->parseNumber($matches[1]);
            $rest = trim($matches[2]);
        }

        if ($quantity !== null) {
            if ($quantity <= 0 || $quantity > 100_000) {
                return null;
            }

            [$description, $numbers] = $this->splitTrailingNumbers($rest);

            if ($numbers === []) {
                return null;
            }

            if (count($numbers) === 1) {
                $lineTotal = $numbers[0];
                $unitCost = round($lineTotal / $quantity, 2);
            } elseif (count($numbers) === 2) {
                $unitCost = $numbers[0];
                $lineTotal = $numbers[1];
            } else {
                $candidateUnitCost = $numbers[0];
                $lineTotal = $numbers[count($numbers) - 1];

                if (abs(($candidateUnitCost * $quantity) - $lineTotal) <= max(0.05, $lineTotal * 0.02)) {
                    $unitCost = $candidateUnitCost;
                } else {
                    $unitCost = $numbers[count($numbers) - 2];
                }
            }

            if ($unitCost < 0 || $lineTotal < 0) {
                return null;
            }

            [$code, $cleanDescription] = $this->extractCode($description);

            if ($cleanDescription === null) {
                return null;
            }

            return [
                'code' => $code,
                'description' => $cleanDescription,
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
            ];
        }

        [$prefix, $numbers] = $this->splitTrailingNumbers($line);

        if ($prefix === '' || count($numbers) < 3) {
            return null;
        }

        $total = $numbers[count($numbers) - 1];
        $unitCost = $numbers[count($numbers) - 2];
        $qty = $numbers[count($numbers) - 3];

        if ($qty <= 0 || $qty > 100_000 || $unitCost < 0 || $total < 0) {
            return null;
        }

        [$code, $cleanDescription] = $this->extractCode($prefix);

        if ($cleanDescription === null) {
            return null;
        }

        return [
            'code' => $code,
            'description' => $cleanDescription,
            'quantity' => $qty,
            'unit_cost' => $unitCost,
        ];
    }

    /**
     * @return array{0: string, 1: array<int, float>}
     */
    private function splitTrailingNumbers(string $text): array
    {
        $tokens = preg_split('/\s+/u', trim($text)) ?: [];
        $numbers = [];
        $currencyTokens = ['$', '€', 'MX$', 'USD', 'MXN'];

        while ($tokens !== []) {
            $last = end($tokens);

            if (! is_string($last)) {
                break;
            }

            $clean = trim($last);
            $clean = rtrim($clean, ',;.');
            $clean = preg_replace('/^(?:MX\$|MXN|USD|\$|€)/u', '', $clean) ?? $clean;

            if ($clean === '' || ! $this->isNumericToken($clean)) {
                break;
            }

            array_unshift($numbers, $this->parseNumber($clean));
            array_pop($tokens);

            while ($tokens !== []) {
                $previous = end($tokens);

                if (! is_string($previous) || ! in_array(Str::upper($previous), $currencyTokens, true)) {
                    break;
                }

                array_pop($tokens);
            }
        }

        return [trim(implode(' ', $tokens)), $numbers];
    }

    private function isNumericToken(string $token): bool
    {
        return (bool) preg_match('/^\d{1,3}(?:[.,]\d{3})*(?:[.,]\d{1,2})?$/', $token)
            || (bool) preg_match('/^\d+(?:[.,]\d+)?$/', $token);
    }

    private function parseNumber(string $value): float
    {
        $clean = preg_replace('/[^\d.,\-]/u', '', $value) ?? '';
        $negative = str_starts_with($clean, '-');
        $clean = ltrim($clean, '-');

        if ($clean === '') {
            return 0.0;
        }

        $hasComma = str_contains($clean, ',');
        $hasDot = str_contains($clean, '.');

        if ($hasComma && $hasDot) {
            if (strrpos($clean, ',') > strrpos($clean, '.')) {
                $clean = str_replace('.', '', $clean);
                $clean = str_replace(',', '.', $clean);
            } else {
                $clean = str_replace(',', '', $clean);
            }
        } elseif ($hasComma) {
            if (preg_match('/,\d{1,2}$/', $clean)) {
                $clean = str_replace(',', '.', $clean);
            } else {
                $clean = str_replace(',', '', $clean);
            }
        }

        return $negative ? -(float) $clean : (float) $clean;
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function extractCode(string $description): array
    {
        $description = trim(preg_replace('/\s+/u', ' ', $description) ?? $description);

        if ($description === '') {
            return [null, null];
        }

        $parts = explode(' ', $description);

        if (count($parts) >= 2) {
            $first = trim($parts[0], ':-#');

            if (preg_match('/^(?:[A-Z]{2,}[A-Z0-9._\/\-]*\d[A-Z0-9._\/\-]*|\d{8,14})$/iu', $first)) {
                array_shift($parts);
                $description = trim(implode(' ', $parts));

                return [$first, $description === '' ? null : $description];
            }
        }

        return [null, $description];
    }

    private function isHeaderOrSummaryLine(string $line): bool
    {
        if (preg_match('/^[\s\-=_*.·:]+$/u', $line)) {
            return true;
        }

        $normalized = Str::lower(Str::ascii($line));

        if (preg_match('/^(?:factura|ticket|folio|fecha|hora|rfc|subtotal|total|iva|impuesto|importe|efectivo|cambio|pago|recibido|recibo|proveedor|emisor|cliente|vendedor|cajero|tel[eé]fono|direcci[oó]n|calle|colonia|ciudad|moneda|gracias|propina|descuento|cantidad|descripci[oó]n|precio|producto\s+cantidad)\b/u', $normalized)) {
            return true;
        }

        return (bool) preg_match('/\b(?:subtotal|total|iva|impuesto|efectivo|cambio|pago|recibido|gracias|propina)\b/u', $normalized);
    }

    private function isTotalsBoundary(string $line): bool
    {
        return (bool) preg_match('/\b(?:subtotal|total|iva|impuesto|efectivo|cambio|pago|recibido|gracias|propina)\b/u', Str::lower(Str::ascii($line)));
    }

    /**
     * @param  array<int, string>  $lines
     * @param  array<int, ExtractedInvoiceLine>  $items
     * @return array{0: float, 1: float, 2: float}
     */
    private function extractTotals(array $lines, array $items, float $taxRate, bool $taxIncluded): array
    {
        $subtotal = null;
        $taxTotal = null;
        $total = null;

        foreach ($lines as $line) {
            $normalized = Str::lower(Str::ascii($line));

            if (str_contains($normalized, 'subtotal')) {
                $value = $this->lastAmount($line);

                if ($value !== null) {
                    $subtotal = $value;
                }

                continue;
            }

            if (preg_match('/\btotal\b/u', $normalized)) {
                $value = $this->lastAmount($line);

                if ($value !== null) {
                    $total = $value;
                }
            }

            if (preg_match('/\b(?:iva|impuesto)\b/u', $normalized) && ! str_contains($normalized, 'incluido')) {
                $value = $this->lastAmount($line);

                if ($value !== null && $value > 0) {
                    $taxTotal = $value;
                }
            }
        }

        $computedSubtotal = 0.0;
        $computedTax = 0.0;
        $computedTotal = 0.0;

        foreach ($items as $item) {
            $base = $item->quantity * $item->unitCost;
            $rate = $item->taxRate > 0 ? $item->taxRate : $taxRate;

            if ($item->taxIncluded || $taxIncluded) {
                $lineSubtotal = $base / (1 + ($rate / 100));
                $lineTax = $base - $lineSubtotal;
                $lineTotal = $base;
            } else {
                $lineSubtotal = $base;
                $lineTax = $base * ($rate / 100);
                $lineTotal = $base + $lineTax;
            }

            $computedSubtotal += $lineSubtotal;
            $computedTax += $lineTax;
            $computedTotal += $lineTotal;
        }

        if ($subtotal === null) {
            if ($total !== null && $taxTotal !== null) {
                $subtotal = max(0.0, $total - $taxTotal);
            } else {
                $subtotal = $computedSubtotal;
            }
        }

        if ($taxTotal === null) {
            if ($total !== null && $total >= $subtotal) {
                $taxTotal = $total - $subtotal;
            } else {
                $taxTotal = $computedTax;
            }
        }

        if ($total === null) {
            $total = $subtotal !== null && $taxTotal !== null ? $subtotal + $taxTotal : $computedTotal;
        }

        return [$subtotal, $taxTotal, $total];
    }

    private function lastAmount(string $line): ?float
    {
        $line = preg_replace('/\d{1,2}(?:[.,]\d{1,2})?\s*%/u', '', $line) ?? $line;

        if (! preg_match_all('/\$?\s*(\d[\d.,]*)/u', $line, $matches)) {
            return null;
        }

        $values = array_map(fn (string $value): float => $this->parseNumber($value), $matches[1]);
        $values = array_values(array_filter($values, fn (float $value): bool => $value >= 0));

        if ($values === []) {
            return null;
        }

        return end($values);
    }
}
