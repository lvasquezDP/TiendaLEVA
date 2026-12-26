<?php

namespace App\Services\Catalog;

use App\Models\SeedCatalogItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SeedCatalogImporter
{
    /**
     * @var list<string>
     */
    public const REQUIRED_HEADERS = ['codigo_barras', 'nombre'];

    /**
     * @return array{total: int, created: int, updated: int, unchanged: int, skipped: int}
     */
    public function importFile(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw ValidationException::withMessages([
                'file' => "No se pudo leer el archivo CSV: {$path}",
            ]);
        }

        $stream = fopen($path, 'rb');

        if ($stream === false) {
            throw ValidationException::withMessages(['file' => 'No se pudo abrir el archivo CSV.']);
        }

        try {
            $headerLine = fgets($stream);

            if ($headerLine === false || trim($headerLine) === '') {
                throw ValidationException::withMessages(['file' => 'El archivo CSV está vacío.']);
            }

            $headerLine = preg_replace('/^\xEF\xBB\xBF/', '', $headerLine) ?? $headerLine;
            $delimiter = substr_count($headerLine, ';') > substr_count($headerLine, ',') ? ';' : ',';
            $headerCells = str_getcsv(rtrim($headerLine, "\r\n"), $delimiter, '"', '');
            $headers = [];

            foreach ($headerCells as $index => $header) {
                $key = mb_strtolower(trim((string) $header));
                if ($key !== '') {
                    $headers[$key] = $index;
                }
            }

            $missing = array_diff(self::REQUIRED_HEADERS, array_keys($headers));

            if ($missing !== []) {
                throw ValidationException::withMessages([
                    'file' => 'Faltan columnas obligatorias: '.implode(', ', $missing).'.',
                ]);
            }

            $rows = [];

            while (($cells = fgetcsv($stream, 0, $delimiter, '"', '')) !== false) {
                if ($cells === [null] || (count($cells) === 1 && trim((string) $cells[0]) === '')) {
                    continue;
                }

                $row = [];

                foreach ($headers as $key => $index) {
                    $row[$key] = trim((string) ($cells[$index] ?? ''));
                }

                $rows[] = $row;
            }
        } finally {
            fclose($stream);
        }

        $summary = ['total' => count($rows), 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0];
        $seen = [];

        DB::transaction(function () use ($rows, &$summary, &$seen): void {
            foreach ($rows as $row) {
                $barcode = trim((string) ($row['codigo_barras'] ?? ''));
                $name = trim((string) ($row['nombre'] ?? ''));

                if ($barcode === '' || $name === '' || isset($seen[$barcode])) {
                    $summary['skipped']++;

                    continue;
                }

                $seen[$barcode] = true;
                $imageUrl = trim((string) ($row['imagen_url'] ?? '')) ?: null;
                $attributes = [
                    'name' => $name,
                    'brand' => trim((string) ($row['marca'] ?? '')) ?: null,
                    'presentation' => trim((string) ($row['presentacion'] ?? '')) ?: null,
                    'category' => trim((string) ($row['categoria'] ?? '')) ?: null,
                    'unit' => trim((string) ($row['unidad'] ?? '')) ?: 'pieza',
                    'image_url' => $imageUrl,
                    'source' => trim((string) ($row['fuente'] ?? '')) ?: null,
                    'source_url' => trim((string) ($row['fuente_url'] ?? '')) ?: null,
                    'completeness' => is_numeric($row['completitud'] ?? null) ? round((float) $row['completitud'], 2) : null,
                    'scans' => is_numeric($row['escaneos'] ?? null) ? (int) $row['escaneos'] : null,
                ];

                /** @var SeedCatalogItem|null $item */
                $item = SeedCatalogItem::query()->where('barcode', $barcode)->first();

                if ($item === null) {
                    SeedCatalogItem::query()->create($attributes + [
                        'barcode' => $barcode,
                        'image_status' => $imageUrl !== null ? SeedCatalogItem::IMAGE_PENDING : SeedCatalogItem::IMAGE_MISSING,
                    ]);
                    $summary['created']++;

                    continue;
                }

                $previousUrl = $item->image_url;
                $item->fill($attributes);

                if ($imageUrl !== $previousUrl) {
                    if ($imageUrl === null) {
                        $item->fill([
                            'image_status' => SeedCatalogItem::IMAGE_MISSING,
                            'image_error' => null,
                        ]);
                    } else {
                        $item->fill([
                            'image_status' => SeedCatalogItem::IMAGE_PENDING,
                            'image_error' => null,
                        ]);
                    }
                }

                if ($item->isDirty()) {
                    $item->save();
                    $summary['updated']++;
                } else {
                    $summary['unchanged']++;
                }
            }
        });

        return $summary;
    }
}
