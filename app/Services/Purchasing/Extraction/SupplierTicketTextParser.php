<?php

namespace App\Services\Purchasing\Extraction;

use Illuminate\Support\Str;

/**
 * Interpreta texto OCR de tickets no fiscales de proveedor (preventas, notas de
 * remisión, órdenes de venta). Reconoce varios formatos frecuentes en México.
 */
class SupplierTicketTextParser
{
    private const MONTHS = [
        'enero' => 1,
        'febrero' => 2,
        'marzo' => 3,
        'abril' => 4,
        'mayo' => 5,
        'junio' => 6,
        'julio' => 7,
        'agosto' => 8,
        'septiembre' => 9,
        'setiembre' => 9,
        'octubre' => 10,
        'noviembre' => 11,
        'diciembre' => 12,
    ];

    public function parse(string $text, string $extractor = 'tesseract'): ?ExtractedInvoice
    {
        $lines = $this->normalizeLines($text);

        if ($lines === []) {
            return null;
        }

        $layout = $this->detectLayout($lines);

        if ($layout === null) {
            return null;
        }

        $items = match ($layout) {
            'dizory' => $this->parseDizoryItems($lines),
            'code_rows' => $this->parseCodeRowItems($lines),
            'pedigree' => $this->parsePedigreeItems($lines),
            'legil' => $this->parseLegilItems($lines),
            default => [],
        };

        if ($items === []) {
            return null;
        }

        $totals = $this->extractTotals($lines, $items, $layout);
        $taxRate = round($totals['tax_rate'], 2);
        $taxIncluded = $totals['tax_included'];
        $extractedLines = [];

        foreach ($items as $index => $item) {
            $extractedLines[] = new ExtractedInvoiceLine(
                lineNumber: $index + 1,
                code: $item['code'] ?? null,
                description: $item['description'] ?? null,
                quantity: round($item['quantity'], 3),
                unitCost: round($item['unit_cost'], 2),
                taxRate: $taxRate,
                taxIncluded: $taxIncluded,
                raw: $item['raw'] ?? [],
            );
        }

        return new ExtractedInvoice(
            supplierName: $this->extractSupplierName($layout, $lines) ?? 'Proveedor no identificado',
            supplierDocument: null,
            documentNumber: $this->extractDocumentNumber($lines),
            purchasedAt: $this->extractDate($lines),
            currency: $this->extractCurrency($lines) ?? 'MXN',
            lines: $extractedLines,
            subtotal: round($totals['subtotal'], 2),
            taxTotal: round($totals['tax_total'], 2),
            total: round($totals['total'], 2),
            meta: [
                'extractor' => $extractor,
                'document_type' => 'ticket',
                'ticket_layout' => $layout,
                'lines_detected' => count($extractedLines),
                'discount' => round($totals['discount'], 2),
                'ieps' => round($totals['ieps'], 2),
            ],
            rawText: $text,
        );
    }

    /**
     * @return array<int, string>
     */
    private function normalizeLines(string $text): array
    {
        $normalized = str_replace(["\r\n", "\r", "\f"], "\n", $text);
        $lines = [];

        foreach (explode("\n", $normalized) as $rawLine) {
            $line = trim(preg_replace('/[ \t]+/u', ' ', $rawLine) ?? '');

            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function detectLayout(array $lines): ?string
    {
        $text = implode("\n", $lines);
        $ascii = Str::upper(Str::ascii($text));

        if (preg_match_all('/CANT(?:IDAD)?\.?\s*[:.]?\s*[\d.,]+\s*,?\s*TOTAL\s*[:.]?\s*\$?\s*[\d.,]+/u', $ascii) >= 1) {
            return 'dizory';
        }

        if (str_contains($ascii, 'SUBTOT') && (str_contains($ascii, 'PROD DESCRIPCION') || preg_match('/PROD\s+DESCRIPCION/u', $ascii) === 1)) {
            return 'pedigree';
        }

        if (preg_match('/NO\.?\s*CLAVE\s+CANT\s+PRECIO\s+IMPORTE/u', $ascii) === 1
            || (str_contains($ascii, 'CLAVE') && str_contains($ascii, 'IMPORTE'))) {
            return 'code_rows';
        }

        if (preg_match('/CANT\s+DESCRIPCION\s+TOT\b/u', $ascii) === 1) {
            return 'legil';
        }

        return null;
    }

    /**
     * @param  array<int, string>  $lines
     * @return array<int, array{code: string|null, description: string|null, quantity: float, unit_cost: float, raw: array<string, mixed>}>
     */
    private function parseDizoryItems(array $lines): array
    {
        $items = [];
        $descriptionLines = [];
        $inItems = false;

        foreach ($lines as $line) {
            $ascii = Str::upper(Str::ascii($line));

            if ($inItems && preg_match('/^(?:SUBTOTAL|SUB\s+TOTAL|IEPS|IVA|TOTAL)\b/u', $ascii)) {
                break;
            }

            if (str_contains($ascii, 'DETALLE') || preg_match('/PRODUCTO\s+PRECIO/u', $ascii)) {
                $inItems = true;
                $descriptionLines = [];

                continue;
            }

            if (! $inItems) {
                continue;
            }

            if (preg_match(
                '/\b(\d{1,4}(?:[.,]\d{1,3})?)\s*,?\s*CANT(?:IDAD)?\.?\s*[:.]?\s*(\d{1,4}(?:[.,]\d{1,3})?)\s*,?\s*TOTAL\s*[:.]?\s*\$?\s*(\d{1,4}(?:[.,]\d{1,3})?)/iu',
                $line,
                $matches
            )) {
                $price = $this->parseNumber($matches[1]);
                $quantity = $this->parseNumber($matches[2]);
                $printedTotal = $this->parseNumber($matches[3]);
                $description = $this->cleanDescription(implode(' ', $descriptionLines));

                if ($quantity > 0 && $price >= 0 && $description !== null) {
                    $items[] = [
                        'code' => null,
                        'description' => $description,
                        'quantity' => $quantity,
                        'unit_cost' => $price > 0 ? $price : ($printedTotal / $quantity),
                        'raw' => [
                            'ocr_line' => $line,
                            'ocr_description' => $descriptionLines,
                            'printed_total' => $printedTotal,
                        ],
                    ];
                }

                $descriptionLines = [];

                continue;
            }

            if (preg_match('/^(?:PRODUCTO|PRECIO|DETALLE|CLIENTE|DIRECCION|RUTA|RFC|FECHA|ID PEDIDO|NOMBRE Y FIRMA)\b/u', $ascii)) {
                continue;
            }

            if (preg_match('/[A-Za-z]{2,}/u', $line)) {
                $descriptionLines[] = $line;
            }
        }

        return $items;
    }

    /**
     * @param  array<int, string>  $lines
     * @return array<int, array{code: string|null, description: string|null, quantity: float, unit_cost: float, raw: array<string, mixed>}>
     */
    private function parseCodeRowItems(array $lines): array
    {
        $items = [];
        $descriptionLines = [];
        $inItems = false;

        foreach ($lines as $line) {
            $ascii = Str::upper(Str::ascii($line));

            if ($inItems && preg_match('/^(?:SUBTOTAL|SUB\s+TOTAL|DESCUENTO|IVA|TOTAL\s+A\s+PAGAR|TOTAL\b)/u', $ascii)) {
                break;
            }

            if (preg_match('/DESCRIPCION|NO\.?\s*CLAVE|CLAVE\s+CANT/u', $ascii) && ! preg_match('/\d{5,}/u', $line)) {
                $inItems = true;
                $descriptionLines = [];

                continue;
            }

            if (str_contains($ascii, 'DESCUENTOS')) {
                break;
            }

            if (! $inItems) {
                continue;
            }

            $row = $this->parseCodeRow($line);

            if ($row !== null) {
                $description = $this->cleanDescription(implode(' ', $descriptionLines))
                    ?? ($row['code'] !== null ? 'Producto '.$row['code'] : null);

                $items[] = [
                    'code' => $row['code'],
                    'description' => $description,
                    'quantity' => $row['quantity'],
                    'unit_cost' => $row['unit_cost'],
                    'raw' => [
                        'ocr_line' => $line,
                        'ocr_description' => $descriptionLines,
                        'printed_total' => $row['printed_total'],
                    ],
                ];

                $descriptionLines = [];

                continue;
            }

            if (preg_match('/^[[:alpha:]ÁÉÍÓÚÑáéíóúñ].*$/u', $line)
                && preg_match('/[A-Za-zÁÉÍÓÚÑáéíóúñ]{2,}/u', $line)
                && ! preg_match('/NO\.?\s*CLAVE|PRECIO|IMPORTE/u', $ascii)) {
                $descriptionLines[] = trim($line);
            }
        }

        return $items;
    }

    /**
     * @return array{code: string|null, quantity: float, unit_cost: float, printed_total: float|null}|null
     */
    private function parseCodeRow(string $line): ?array
    {
        if (! preg_match('/(?<!\d)(0\d{4,9}|\d{6,10})(?!\d)/u', $line, $codeMatch, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $code = $codeMatch[1][0];
        $offset = $codeMatch[1][1] + strlen($code);
        $rest = substr($line, $offset);
        $rest = preg_replace('/(\d)\s+([.,])(\d)/u', '$1$2$3', $rest) ?? $rest;

        if (! preg_match_all('/\d+(?:[.,]\d+)?/u', $rest, $tokens, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $decimals = [];
        $integers = [];

        foreach ($tokens[0] as [$token, $position]) {
            $isDecimal = preg_match('/[.,]\d/u', $token) === 1;
            $value = $this->parseNumber($token);

            if ($isDecimal) {
                $decimals[] = ['value' => $value, 'position' => $position];
            } elseif ($value > 0) {
                $integers[] = ['value' => $value, 'position' => $position];
            }
        }

        if ($decimals === []) {
            return null;
        }

        $price = null;
        $printedTotal = null;

        if (count($decimals) >= 2) {
            $amountToken = $decimals[count($decimals) - 1];
            $priceToken = $decimals[count($decimals) - 2];
            $price = $priceToken['value'];
            $printedTotal = $amountToken['value'];
            $quantity = $this->inferQuantity($integers, $priceToken['position'], $price, $printedTotal);
        } else {
            $priceToken = $decimals[0];
            $price = $priceToken['value'];
            $quantity = $this->firstQuantity($integers, $priceToken['position']);
        }

        if ($price <= 0 || $price > 1_000_000 || $quantity <= 0 || $quantity > 1_000_000) {
            return null;
        }

        return [
            'code' => $code,
            'quantity' => $quantity,
            'unit_cost' => $price,
            'printed_total' => $printedTotal,
        ];
    }

    /**
     * @param  array<int, array{value: float, position: int}>  $integers
     */
    private function inferQuantity(array $integers, int $pricePosition, float $price, float $printedTotal): float
    {
        $candidates = array_values(array_filter(
            $integers,
            fn (array $token): bool => $token['position'] < $pricePosition
        ));

        $best = null;
        $bestDiff = null;
        $tolerance = max(0.06, $printedTotal * 0.02);

        foreach ($candidates as $candidate) {
            $diff = abs(($candidate['value'] * $price) - $printedTotal);

            if ($bestDiff === null || $diff < $bestDiff) {
                $best = $candidate['value'];
                $bestDiff = $diff;
            }
        }

        if ($best !== null && $bestDiff !== null && $bestDiff <= $tolerance) {
            return $best;
        }

        if ($price > 0) {
            $inferred = round($printedTotal / $price);

            if ($inferred > 0 && $inferred <= 100_000
                && abs(($inferred * $price) - $printedTotal) <= $tolerance) {
                return $inferred;
            }
        }

        if ($best !== null) {
            return $best;
        }

        return 1.0;
    }

    /**
     * @param  array<int, array{value: float, position: int}>  $integers
     */
    private function firstQuantity(array $integers, int $pricePosition): float
    {
        foreach ($integers as $candidate) {
            if ($candidate['position'] < $pricePosition) {
                return $candidate['value'];
            }
        }

        return 1.0;
    }

    /**
     * @param  array<int, string>  $lines
     * @return array<int, array{code: string|null, description: string|null, quantity: float, unit_cost: float, raw: array<string, mixed>}>
     */
    private function parsePedigreeItems(array $lines): array
    {
        $items = [];
        $inItems = false;
        $pendingCode = null;
        $pendingDescription = [];

        foreach ($lines as $line) {
            $ascii = Str::upper(Str::ascii($line));

            if ($inItems && preg_match('/^(?:PIEZAS|DESCUENTOS|IVA|SUBTOTAL|TOTAL)\b/u', $ascii)) {
                break;
            }

            if (preg_match('/^PROD\s+DESCRIPCION/u', $ascii) || preg_match('/^CANT\.?\s+PRECIO/u', $ascii)) {
                $inItems = true;

                continue;
            }

            if (! $inItems) {
                continue;
            }

            if (preg_match('/^(\d{3,10})\s+([A-Za-zÁÉÍÓÚÑáéíóúñ].*)$/u', $line, $matches)) {
                $pendingCode = $matches[1];
                $pendingDescription = [trim($matches[2])];

                continue;
            }

            if (preg_match(
                '/^(\d{1,4}(?:[.,]\d{1,3})?)\s+(\d{1,5}(?:[.,]\d{1,2})?)\s+(\d{1,5}(?:[.,]\d{1,2})?)\s+(\d{1,6}(?:[.,]\d{1,2})?)\b/u',
                $line,
                $matches
            )) {
                $quantity = $this->parseNumber($matches[1]);
                $price = $this->parseNumber($matches[2]);
                $discount = $this->parseNumber($matches[3]);
                $printedTotal = $this->parseNumber($matches[4]);

                if ($quantity > 0 && $printedTotal > 0 && $price > 0) {
                    if (abs(($price * $quantity) - $printedTotal) > max(1.0, $printedTotal * 0.1)
                        && abs((($price / 100) * $quantity) - $printedTotal) <= max(0.1, $printedTotal * 0.03)) {
                        $price /= 100;
                    }

                    $description = $this->cleanDescription(implode(' ', $pendingDescription));

                    if ($description !== null) {
                        $items[] = [
                            'code' => $pendingCode,
                            'description' => $description,
                            'quantity' => $quantity,
                            'unit_cost' => $price,
                            'raw' => [
                                'ocr_line' => $line,
                                'ocr_description' => $pendingDescription,
                                'printed_discount' => $discount,
                                'printed_total' => $printedTotal,
                            ],
                        ];
                    }
                }

                $pendingCode = null;
                $pendingDescription = [];

                continue;
            }

            if ($pendingCode !== null && preg_match('/[A-Za-z]{2,}/u', $line) && ! preg_match('/^\d/u', $line)) {
                $pendingDescription[] = trim($line);
            }
        }

        return $items;
    }

    /**
     * @param  array<int, string>  $lines
     * @return array<int, array{code: string|null, description: string|null, quantity: float, unit_cost: float, raw: array<string, mixed>}>
     */
    private function parseLegilItems(array $lines): array
    {
        $items = [];
        $inItems = false;

        foreach ($lines as $line) {
            $ascii = Str::upper(Str::ascii($line));

            if (preg_match('/^CANT\s+DESCRIPCION\s+TOT\b/u', $ascii)) {
                $inItems = true;

                continue;
            }

            if (! $inItems) {
                continue;
            }

            if (preg_match('/^(?:DESGLOSE|TOTAL\b|GRACIAS|TICKET\s+SIN)/u', $ascii)) {
                break;
            }

            if (preg_match('/^(\d{1,4})\s+(.+?)\s+\$?(\d{1,6}(?:[.,]\d{1,2})?)$/u', $line, $matches)) {
                $quantity = $this->parseNumber($matches[1]);
                $description = $this->cleanDescription($matches[2]);
                $printedTotal = $this->parseNumber($matches[3]);

                if ($quantity > 0 && $printedTotal > 0 && $description !== null) {
                    $items[] = [
                        'code' => null,
                        'description' => $description,
                        'quantity' => $quantity,
                        'unit_cost' => $printedTotal / $quantity,
                        'raw' => [
                            'ocr_line' => $line,
                            'printed_total' => $printedTotal,
                        ],
                    ];
                }
            }
        }

        return $items;
    }

    /**
     * @param  array<int, string>  $lines
     * @param  array<int, array{code: string|null, description: string|null, quantity: float, unit_cost: float, raw: array<string, mixed>}>  $items
     * @return array{subtotal: float, tax_total: float, total: float, tax_rate: float, tax_included: bool, discount: float, ieps: float}
     */
    private function extractTotals(array $lines, array $items, string $layout): array
    {
        $printedSubtotal = null;
        $printedTax = null;
        $printedIeps = null;
        $printedTotal = null;
        $printedDiscount = null;
        $printedRate = null;

        foreach ($lines as $line) {
            $ascii = Str::upper(Str::ascii($line));

            if ($printedRate === null && preg_match('/\bIVA\b[^%\d]{0,10}(\d{1,2}(?:[.,]\d{1,2})?)\s*%/u', $ascii, $rateMatch)) {
                $printedRate = $this->parseNumber($rateMatch[1]);
            }

            if (str_contains($ascii, 'SUBTOTAL') || str_contains($ascii, 'SUB TOTAL')) {
                $amount = $this->lastAmount($line);

                if ($amount !== null && $printedSubtotal === null) {
                    $printedSubtotal = $amount;
                }

                continue;
            }

            if (preg_match('/\bIEPS\b/u', $ascii)) {
                $amount = $this->lastAmount($line);

                if ($amount !== null && $printedIeps === null) {
                    $printedIeps = $amount;
                }

                continue;
            }

            if (preg_match('/\bIVA\b/u', $ascii)) {
                $amount = $this->lastAmount($line);

                if ($amount !== null && $printedTax === null) {
                    $printedTax = $amount;
                }

                continue;
            }

            if (preg_match('/^(?:DESCUENTO|DESCUENTO\s+GLOBAL)\b/u', $ascii)) {
                $amount = $this->lastAmount($line);

                if ($amount !== null && $printedDiscount === null) {
                    $printedDiscount = $amount;
                }

                continue;
            }

            if (preg_match('/^(?:TOTAL\s+A\s+PAGAR|TOTAL\b)/u', $ascii) && ! str_contains($ascii, 'SUBTOTAL') && ! str_contains($ascii, 'CAJETILLAS')) {
                $amount = $this->lastAmount($line);

                if ($amount !== null) {
                    $printedTotal = $amount;
                }
            }
        }

        if ($printedIeps !== null && $printedIeps > 0) {
            $printedTax = ($printedTax ?? 0.0) + $printedIeps;
        }

        $lineSum = 0.0;

        foreach ($items as $item) {
            $lineSum += $item['quantity'] * $item['unit_cost'];
        }

        $lineSum = round($lineSum, 2);
        $tolerance = max(0.05, $lineSum * 0.005);
        $taxIncluded = false;

        if ($printedSubtotal !== null) {
            if (abs($lineSum - $printedSubtotal) <= $tolerance) {
                $taxIncluded = false;
            } elseif ($lineSum > $printedSubtotal + max(0.5, $printedSubtotal * 0.02)) {
                $taxIncluded = true;
            }
        } elseif ($printedTotal !== null && abs($lineSum - $printedTotal) <= max(0.05, $printedTotal * 0.005)) {
            $taxIncluded = true;
        }

        $taxRate = 0.0;

        if ($printedTax !== null && $printedSubtotal !== null && $printedSubtotal > 0) {
            $taxRate = ($printedTax / $printedSubtotal) * 100;
        } elseif ($printedTax !== null && $printedSubtotal === null && $printedTotal !== null && $printedTotal > 0) {
            $base = $taxIncluded ? max(0.01, $printedTotal - $printedTax) : max(0.01, $printedTotal - $printedTax);

            if ($base > 0) {
                $taxRate = ($printedTax / $base) * 100;
            }
        } elseif ($taxIncluded && $printedSubtotal !== null && $printedSubtotal > 0 && $lineSum > $printedSubtotal) {
            $taxRate = max(0.0, (($lineSum / $printedSubtotal) - 1) * 100);
        } elseif ($printedRate !== null) {
            $taxRate = $printedRate;
        }

        $taxRate = max(0.0, min(100.0, $taxRate));

        if ($taxIncluded) {
            $computedSubtotal = $taxRate > 0 ? $lineSum / (1 + ($taxRate / 100)) : $lineSum;
            $computedTax = $lineSum - $computedSubtotal;
            $computedTotal = $lineSum;
        } else {
            $computedSubtotal = $lineSum;
            $computedTax = $lineSum * ($taxRate / 100);
            $computedTotal = $lineSum + $computedTax;
        }

        $discount = $printedDiscount ?? 0.0;

        $subtotal = $printedSubtotal ?? $computedSubtotal;
        $taxTotal = $printedTax;
        $total = $printedTotal;

        if ($taxTotal === null) {
            $taxTotal = $computedTax;
        }

        if ($total === null) {
            $total = $printedSubtotal !== null && $taxTotal !== null && ! $taxIncluded
                ? $printedSubtotal + $taxTotal
                : $computedTotal;
        }

        // Si las líneas cuadran con el subtotal impreso pero el total no corresponde
        // (redondeo o dígitos perdidos por OCR), se recalcula desde subtotal + impuestos.
        if ($printedSubtotal !== null && $printedTotal !== null) {
            $subtotalMatchesLines = abs($computedSubtotal - $printedSubtotal) <= max(0.1, $printedSubtotal * 0.005);
            $expectedTotal = $printedSubtotal + max(0.0, $taxTotal) - max(0.0, $discount);

            if ($subtotalMatchesLines && abs($printedTotal - $expectedTotal) > max(0.10, $expectedTotal * 0.002)) {
                $total = $expectedTotal;
            }
        }

        // Si el total impreso está claramente mal leído (p. ej. 017.50 en lugar de 617.50),
        // se prefiere el total calculado a partir del subtotal y los impuestos.
        if ($printedTotal !== null && $printedSubtotal !== null && $printedTax !== null) {
            $expectedTotal = $printedSubtotal + $printedTax - max(0.0, $discount);

            if (abs($printedTotal - $expectedTotal) > max(1.0, $expectedTotal * 0.05)) {
                $total = $expectedTotal;
            }
        }

        return [
            'subtotal' => $subtotal,
            'tax_total' => max(0.0, $taxTotal),
            'total' => $total,
            'tax_rate' => $taxRate,
            'tax_included' => $taxIncluded,
            'discount' => $discount,
            'ieps' => $printedIeps ?? 0.0,
        ];
    }

    private function lastAmount(string $line): ?float
    {
        if (preg_match('/\d[\d.,]*\s*[)\]}]/u', $line)) {
            return null;
        }

        $line = preg_replace('/\d{1,2}(?:[.,]\d{1,2})?\s*%/u', '', $line) ?? $line;
        $line = preg_replace('/(\d)\s+([.,])(\d)/u', '$1$2$3', $line) ?? $line;

        if (! preg_match_all('/\$?\s*(\d{1,3}(?:[.,]\d{3})+(?:[.,]\d{1,2})?|\d+(?:[.,]\d{1,2})?)/u', $line, $matches)) {
            return null;
        }

        $values = array_map(fn (string $value): float => $this->parseNumber($value), $matches[1]);
        $values = array_values(array_filter($values, fn (float $value): bool => $value >= 0));

        if ($values === []) {
            return null;
        }

        return end($values);
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function extractSupplierName(string $layout, array $lines): ?string
    {
        if ($layout === 'code_rows') {
            if (preg_match('/\bLALA\b/iu', implode(' ', $lines)) === 1) {
                return 'LALA';
            }

            return null;
        }

        if ($layout === 'legil') {
            foreach (array_slice($lines, 0, 12) as $line) {
                if (preg_match('/^(Distribuciones|Distribuidora)\s+[A-Za-z0-9.&]+/iu', $line, $matches)) {
                    return $this->cleanSupplierName($matches[0]);
                }
            }

            return null;
        }

        if ($layout === 'dizory') {
            foreach (array_slice($lines, 0, 8) as $line) {
                $ascii = Str::upper(Str::ascii($line));

                if (preg_match('/^(?:DIZORY|DISTRIBUIDORA|DISTRIBUCIONES|COMERCIALIZADORA|ALIMENTOS|LACTEOS|GRUPO)\b/u', $ascii)) {
                    return $this->cleanSupplierName($line);
                }
            }

            return null;
        }

        return null;
    }

    private function cleanSupplierName(string $value): ?string
    {
        $value = preg_replace('/\b(?:rfc|emisor)\b/iu', ' ', $value) ?? $value;
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value, " \t\n\r\0\x0B:-|.,");

        if ($value === '' || mb_strlen($value) < 3 || ! preg_match('/[A-Za-zÁÉÍÓÚÑáéíóúñ]{2,}/u', $value)) {
            return null;
        }

        return mb_substr($value, 0, 160);
    }

    private function cleanDescription(string $value): ?string
    {
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);
        $value = preg_replace('/\s*\(?\s*PROMOC\w*.*$/iu', '', $value) ?? $value;
        $value = trim($value, " \t\n\r\0\x0B-|*.,;:`'\"‘’“”");

        if ($value === '' || mb_strlen($value) < 2 || ! preg_match('/[A-Za-zÁÉÍÓÚÑáéíóúñ]{2,}/u', $value)) {
            return null;
        }

        return mb_substr($value, 0, 255);
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function extractDocumentNumber(array $lines): ?string
    {
        foreach ($lines as $line) {
            if (preg_match('/(?:Ord(?:en)?\.?\s*(?:No|N[uú]m)\.?|Folio|Factura|Ticket|Documento|Recibo)\s*(?:No\.?|N[uú]m\.?)?\s*[:#\-]?\s*([A-Z0-9][A-Z0-9\-\/]{1,30})/iu', $line, $matches)) {
                $candidate = strtoupper(trim($matches[1], " \t\n\r\0\x0B:#-/"));

                if ($candidate === '' || preg_match('/^0+$/', $candidate) || ! preg_match('/\d/', $candidate)) {
                    continue;
                }

                $normalized = Str::lower(Str::ascii($candidate));

                if (in_array($normalized, ['de', 'del', 'electronica', 'fiscal', 'publica', 'contado', 'credito', 'venta', 'compra', 'cliente', 'proveedor', 'pedido'], true)) {
                    continue;
                }

                return mb_substr($candidate, 0, 80);
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function extractDate(array $lines): ?string
    {
        $prioritized = [];
        $secondary = [];

        foreach ($lines as $line) {
            $ascii = Str::lower(Str::ascii($line));

            if (preg_match('/fecha\s+de\s+(?:pedido|compra|venta)/u', $ascii)) {
                $prioritized[] = $line;
            } elseif (preg_match('/\bfecha\b/u', $ascii) && ! preg_match('/impres|venc|entrega|visita|ruta/u', $ascii)) {
                $prioritized[] = $line;
            } elseif (! preg_match('/impres|visita|entrega|venc/u', $ascii)) {
                $secondary[] = $line;
            }
        }

        foreach (array_merge($prioritized, $secondary) as $line) {
            $date = $this->parseDateFromLine($line);

            if ($date !== null) {
                return $date;
            }
        }

        return null;
    }

    private function parseDateFromLine(string $line): ?string
    {
        $ascii = Str::lower(Str::ascii($line));

        if (preg_match('/([0-9il|]{1,2})\s+de\s+(enero|febrero|marzo|abril|mayo|junio|julio|agosto|septiembre|setiembre|octubre|noviembre|diciembre)\s+(?:de|del)?\s*(\d{4})\b/u', $ascii, $matches)) {
            $day = (int) str_replace(['i', 'l', '|'], '1', $matches[1]);
            $month = self::MONTHS[$matches[2]] ?? null;
            $year = (int) $matches[3];

            if ($month !== null && checkdate($month, $day, $year)) {
                return sprintf('%04d-%02d-%02d', $year, $month, $day);
            }
        }

        if (preg_match('/\b(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})\b/u', $line, $matches)) {
            if (checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])) {
                return sprintf('%04d-%02d-%02d', (int) $matches[1], (int) $matches[2], (int) $matches[3]);
            }
        }

        if (preg_match('/\b(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})\b/u', $line, $matches)) {
            $day = (int) $matches[1];
            $month = (int) $matches[2];
            $year = (int) $matches[3];

            if (checkdate($month, $day, $year)) {
                return sprintf('%04d-%02d-%02d', $year, $month, $day);
            }

            if (checkdate($day, $month, $year)) {
                return sprintf('%04d-%02d-%02d', $year, $day, $month);
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function extractCurrency(array $lines): ?string
    {
        $text = implode("\n", $lines);

        if (preg_match('/\b(MXN|USD|EUR|COP|GTQ)\b/iu', $text, $matches)) {
            return Str::upper($matches[1]);
        }

        return null;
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
}
