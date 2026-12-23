<?php

namespace App\Services\Purchasing;

use App\Models\Supplier;
use App\Models\SupplierProductMapping;
use App\Models\Tenant;
use App\Services\Purchasing\Extraction\ExtractedInvoiceLine;
use Illuminate\Support\Str;

class ProductMatcher
{
    public function normalizeCode(?string $value): string
    {
        return Str::upper(trim((string) $value));
    }

    public function matchSupplier(Tenant $tenant, ?string $rfc, ?string $name = null): ?Supplier
    {
        $suppliers = $tenant->suppliers()->get();
        $normalized = $this->normalizeCode($rfc);

        if ($normalized !== '') {
            $byRfc = $suppliers->first(fn (Supplier $supplier): bool => $this->normalizeCode($supplier->document) === $normalized);

            if ($byRfc !== null) {
                return $byRfc;
            }
        }

        $normalizedName = $this->normalizeText($name);

        if ($normalizedName === '' || $normalizedName === 'proveedor no identificado') {
            return null;
        }

        $best = null;
        $bestScore = 0.0;

        foreach ($suppliers as $supplier) {
            $supplierName = $this->normalizeText($supplier->name);

            if ($supplierName === '') {
                continue;
            }

            if ($supplierName === $normalizedName || str_contains($normalizedName, $supplierName) || str_contains($supplierName, $normalizedName)) {
                return $supplier;
            }

            similar_text($normalizedName, $supplierName, $percent);

            if ($percent > $bestScore) {
                $bestScore = $percent;
                $best = $supplier;
            }
        }

        return $bestScore >= 78.0 ? $best : null;
    }

    /**
     * @return array{product_id: int|null, match_type: string|null, match_confidence: float|null}
     */
    public function matchLine(Tenant $tenant, ?Supplier $supplier, ExtractedInvoiceLine $line): array
    {
        $code = $this->normalizeCode($line->code);

        if ($supplier !== null && $code !== '') {
            $mapping = SupplierProductMapping::query()
                ->where('tenant_id', $tenant->id)
                ->where('supplier_id', $supplier->id)
                ->where('supplier_code', $code)
                ->first();

            if ($mapping !== null) {
                $exists = $tenant->products()->whereKey($mapping->product_id)->exists();

                if ($exists) {
                    return [
                        'product_id' => $mapping->product_id,
                        'match_type' => 'mapping',
                        'match_confidence' => 100.0,
                    ];
                }
            }
        }

        if ($code !== '') {
            $barcode = $tenant->products()
                ->whereRaw('LOWER(COALESCE(barcode, \'\')) = ?', [Str::lower($code)])
                ->first();

            if ($barcode !== null) {
                return [
                    'product_id' => $barcode->id,
                    'match_type' => 'barcode',
                    'match_confidence' => 95.0,
                ];
            }

            $sku = $tenant->products()
                ->whereRaw('LOWER(sku) = ?', [Str::lower($code)])
                ->first();

            if ($sku !== null) {
                return [
                    'product_id' => $sku->id,
                    'match_type' => 'sku',
                    'match_confidence' => 90.0,
                ];
            }
        }

        $description = $this->normalizeText($line->description);

        if ($description !== '') {
            $bestId = null;
            $bestScore = 0.0;

            foreach ($tenant->products()->get(['id', 'name']) as $product) {
                $score = $this->nameSimilarity($description, $this->normalizeText($product->name));

                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestId = $product->id;
                }
            }

            if ($bestId !== null && $bestScore > 0) {
                return [
                    'product_id' => $bestId,
                    'match_type' => 'name',
                    'match_confidence' => round(min(100, $bestScore), 2),
                ];
            }
        }

        return [
            'product_id' => null,
            'match_type' => null,
            'match_confidence' => null,
        ];
    }

    private function normalizeText(?string $value): string
    {
        $normalized = Str::lower(Str::ascii(trim((string) $value)));
        $normalized = preg_replace('/[^a-z0-9]+/', ' ', $normalized) ?? '';

        return trim($normalized);
    }

    private function nameSimilarity(string $description, string $name): float
    {
        if ($description === '' || $name === '') {
            return 0.0;
        }

        if ($description === $name) {
            return 85.0;
        }

        if (mb_strlen($description) >= 4 && mb_strlen($name) >= 4
            && (str_contains($description, $name) || str_contains($name, $description))) {
            return 75.0;
        }

        similar_text($description, $name, $percent);

        return $percent >= 70 ? (float) $percent : 0.0;
    }
}
