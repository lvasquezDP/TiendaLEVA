<?php

namespace App\Services\Catalog;

use App\Jobs\DownloadSeedCatalogImage;
use App\Models\Product;
use App\Models\SeedCatalogItem;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

class SeedCatalogImageService
{
    public function __construct(private readonly ImageProcessor $processor) {}

    /**
     * @return array{total: int, downloaded: int, failed: int, pending: int, missing: int, total_size_bytes: int}
     */
    public function stats(): array
    {
        $counts = SeedCatalogItem::query()
            ->selectRaw('image_status, COUNT(*) as aggregate')
            ->groupBy('image_status')
            ->pluck('aggregate', 'image_status');

        return [
            'total' => (int) SeedCatalogItem::query()->count(),
            'downloaded' => (int) ($counts[SeedCatalogItem::IMAGE_DOWNLOADED] ?? 0),
            'failed' => (int) ($counts[SeedCatalogItem::IMAGE_FAILED] ?? 0),
            'pending' => (int) ($counts[SeedCatalogItem::IMAGE_PENDING] ?? 0),
            'missing' => (int) ($counts[SeedCatalogItem::IMAGE_MISSING] ?? 0),
            'total_size_bytes' => (int) SeedCatalogItem::query()->sum('image_size_bytes'),
        ];
    }

    public function queuePending(?int $limit = null): int
    {
        $query = SeedCatalogItem::query()
            ->where('image_status', SeedCatalogItem::IMAGE_PENDING)
            ->whereNotNull('image_url')
            ->where('image_url', '!=', '')
            ->orderBy('id');

        if ($limit !== null) {
            $query->limit($limit);
        }

        $count = 0;

        $query->pluck('id')->each(function (int $id) use (&$count): void {
            DownloadSeedCatalogImage::dispatch($id);
            $count++;
        });

        return $count;
    }

    public function retryFailed(): int
    {
        $ids = SeedCatalogItem::query()
            ->where('image_status', SeedCatalogItem::IMAGE_FAILED)
            ->whereNotNull('image_url')
            ->where('image_url', '!=', '')
            ->orderBy('id')
            ->pluck('id');

        SeedCatalogItem::query()
            ->whereIn('id', $ids)
            ->update(['image_status' => SeedCatalogItem::IMAGE_PENDING, 'image_error' => null]);

        $ids->each(fn (int $id) => DownloadSeedCatalogImage::dispatch($id));

        return $ids->count();
    }

    public function download(SeedCatalogItem $item): bool
    {
        $url = trim((string) $item->image_url);

        if ($url === '') {
            $item->update([
                'image_status' => SeedCatalogItem::IMAGE_MISSING,
                'image_error' => null,
            ]);

            return false;
        }

        try {
            $this->assertAllowedUrl($url);

            $response = Http::timeout((int) config('catalog.seed.image_timeout_seconds', 20))
                ->withHeaders(['User-Agent' => 'TiendaLEVA seed catalog/1.0'])
                ->withOptions(['allow_redirects' => false])
                ->get($url);

            if (! $response->successful()) {
                throw new \RuntimeException("Respuesta HTTP {$response->status()} al descargar la imagen.");
            }

            $contentType = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0] ?? ''));

            if (! str_starts_with($contentType, 'image/')) {
                throw new \RuntimeException('La respuesta no es una imagen válida.');
            }

            $contents = $response->body();
            $maxBytes = (int) config('catalog.seed.image_max_bytes', 8 * 1024 * 1024);

            if (strlen($contents) > $maxBytes) {
                throw new \RuntimeException('La imagen supera el tamaño máximo permitido.');
            }

            $processed = $this->processor->process($contents, (int) config('catalog.seed.thumbnail_size', 320));

            $disk = Storage::disk((string) config('catalog.seed.disk', 'local'));
            $directory = 'seed-catalog';
            $base = preg_replace('/[^A-Za-z0-9_-]/', '_', $item->barcode) ?: (string) $item->id;
            $imagePath = "{$directory}/images/{$base}.{$processed['extension']}";
            $thumbPath = "{$directory}/thumbs/{$base}.jpg";

            $oldPaths = array_filter([$item->image_path, $item->image_thumb_path]);
            $disk->put($imagePath, $contents);
            $disk->put($thumbPath, $processed['thumb_bytes']);

            foreach ($oldPaths as $oldPath) {
                if ($oldPath !== $imagePath && $oldPath !== $thumbPath && $disk->exists($oldPath)) {
                    $disk->delete($oldPath);
                }
            }

            $item->update([
                'image_path' => $imagePath,
                'image_thumb_path' => $thumbPath,
                'image_checksum' => $processed['checksum'],
                'image_status' => SeedCatalogItem::IMAGE_DOWNLOADED,
                'image_error' => null,
                'image_size_bytes' => strlen($contents) + strlen($processed['thumb_bytes']),
                'image_fetched_at' => now(),
            ]);

            $this->propagateToProducts($item);

            return true;
        } catch (Throwable $exception) {
            $item->update([
                'image_status' => SeedCatalogItem::IMAGE_FAILED,
                'image_error' => mb_substr($exception->getMessage(), 0, 500),
            ]);

            return false;
        }
    }

    private function assertAllowedUrl(string $url): void
    {
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw new \RuntimeException('La URL de la imagen no es válida.');
        }

        if (! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            throw new \RuntimeException('La URL de la imagen debe usar HTTP o HTTPS.');
        }

        $allowedHosts = config('catalog.seed.allowed_image_hosts', []);

        if (is_array($allowedHosts) && $allowedHosts !== [] && ! in_array(strtolower($parts['host']), array_map('strtolower', $allowedHosts), true)) {
            throw new \RuntimeException('El dominio de la imagen no está permitido.');
        }
    }

    private function propagateToProducts(SeedCatalogItem $item): void
    {
        Product::query()
            ->withoutGlobalScope('tenant')
            ->where('seed_catalog_item_id', $item->id)
            ->where('image_source', 'seed_catalog')
            ->whereNull('image_path')
            ->update([
                'image_path' => $item->image_path,
                'image_thumb_path' => $item->image_thumb_path,
                'image_checksum' => $item->image_checksum,
                'image_size_bytes' => $item->image_size_bytes,
                'image_updated_at' => now(),
                'updated_at' => now(),
            ]);
    }
}
