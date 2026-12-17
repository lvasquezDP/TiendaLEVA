<?php

namespace App\Services\Purchasing\Extraction\Qr;

use Illuminate\Support\Str;

class QrInvoicePayloadParser
{
    private const RFC_PATTERN = '/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/i';

    private const UUID_PATTERN = '/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i';

    public function parse(string $payload): ?QrInvoiceData
    {
        $raw = trim($payload);

        if ($raw === '') {
            return null;
        }

        $url = preg_match('~^https?://~i', $raw) === 1 ? $raw : null;
        $params = [];

        if ($url !== null) {
            $query = parse_url($url, PHP_URL_QUERY);

            if (is_string($query) && $query !== '') {
                parse_str($query, $params);
            }
        } elseif (str_contains($raw, '=')) {
            parse_str($raw, $params);
        }

        $params = array_change_key_case($params, CASE_LOWER);

        $uuid = $this->stringValue($params, ['id', 'uuid', 'cufe']);
        $uuid = $this->normalizeUuid($uuid);

        if ($uuid === null && preg_match(self::UUID_PATTERN, $raw, $matches)) {
            $uuid = Str::upper($matches[0]);
        }

        $supplierDocument = $this->normalizeRfc($this->stringValue($params, ['re', 'rfc', 'rfc_emisor', 'emisor']));
        $recipientDocument = $this->normalizeRfc($this->stringValue($params, ['rr', 'rfc_receptor', 'receptor']));

        $totalRaw = $this->stringValue($params, ['tt', 'total', 'importe']);
        $total = $totalRaw !== null && is_numeric(str_replace(',', '', $totalRaw))
            ? round((float) str_replace(',', '', $totalRaw), 2)
            : null;

        if ($uuid === null && $supplierDocument === null && $total === null) {
            return null;
        }

        $currency = $this->normalizeCurrency($this->stringValue($params, ['moneda', 'currency']))
            ?? ($uuid !== null || $supplierDocument !== null ? 'MXN' : null);

        return new QrInvoiceData(
            raw: $raw,
            url: $url,
            uuid: $uuid,
            supplierDocument: $supplierDocument,
            recipientDocument: $recipientDocument,
            total: $total,
            currency: $currency,
        );
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<int, string>  $keys
     */
    private function stringValue(array $params, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $params[$key] ?? null;

            if (is_string($value)) {
                $value = trim($value);

                if ($value !== '') {
                    return $value;
                }
            }
        }

        return null;
    }

    private function normalizeUuid(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (preg_match(self::UUID_PATTERN, $value, $matches)) {
            return Str::upper($matches[0]);
        }

        return null;
    }

    private function normalizeRfc(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = Str::upper(trim($value));

        return preg_match(self::RFC_PATTERN, $value) === 1 ? $value : null;
    }

    private function normalizeCurrency(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = Str::upper(trim($value));

        return preg_match('/^[A-Z]{3}$/', $value) === 1 ? $value : null;
    }
}
