<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\SeedCatalogItem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductImageService
{
    public function __construct(private readonly ImageProcessor $processor) {}

    public function attachUpload(Product $product, UploadedFile $file): void
    {
        $contents = (string) file_get_contents($file->getRealPath());

        try {
            $processed = $this->processor->process($contents, (int) config('catalog.product_images.thumbnail_size', 320));
        } catch (\InvalidArgumentException $exception) {
            throw ValidationException::withMessages([
                'image' => $exception->getMessage(),
            ]);
        }

        $disk = Storage::disk('local');
        $directory = "tenant-products/{$product->tenant_id}";
        $base = (string) Str::uuid();
        $originalPath = "{$directory}/{$base}.{$processed['extension']}";
        $thumbPath = "{$directory}/{$base}_thumb.jpg";

        $disk->put($originalPath, $contents);
        $disk->put($thumbPath, $processed['thumb_bytes']);

        $this->deleteTenantFiles($product);

        $product->update([
            'image_path' => $originalPath,
            'image_thumb_path' => $thumbPath,
            'image_source' => 'tenant_upload',
            'image_source_url' => null,
            'image_checksum' => $processed['checksum'],
            'image_size_bytes' => strlen($contents) + strlen($processed['thumb_bytes']),
            'image_updated_at' => now(),
        ]);
    }

    public function remove(Product $product): void
    {
        $this->deleteTenantFiles($product);

        if (! $product->hasImage() && $product->image_source === null) {
            return;
        }

        $product->update([
            'image_path' => null,
            'image_thumb_path' => null,
            'image_source' => null,
            'image_source_url' => null,
            'image_checksum' => null,
            'image_size_bytes' => null,
            'image_updated_at' => now(),
        ]);
    }

    public function attachSeedItem(Product $product, SeedCatalogItem $item): void
    {
        $attributes = [
            'seed_catalog_item_id' => $item->id,
            'image_source' => 'seed_catalog',
            'image_source_url' => $item->image_url ?: $item->source_url,
        ];

        if ($item->hasImage()) {
            $attributes += [
                'image_path' => $item->image_path,
                'image_thumb_path' => $item->image_thumb_path,
                'image_checksum' => $item->image_checksum,
                'image_size_bytes' => $item->image_size_bytes,
                'image_updated_at' => now(),
            ];
        } else {
            $attributes += [
                'image_path' => null,
                'image_thumb_path' => null,
                'image_checksum' => null,
                'image_size_bytes' => null,
                'image_updated_at' => null,
            ];
        }

        $product->update($attributes);
    }

    public function attachmentPath(Product $product, bool $thumbnail = false): ?string
    {
        $path = $thumbnail
            ? ($product->image_thumb_path ?: $product->image_path)
            : ($product->image_path ?: $product->image_thumb_path);

        if (! is_string($path) || trim($path) === '') {
            return null;
        }

        return Storage::disk('local')->exists($path) ? $path : null;
    }

    private function deleteTenantFiles(Product $product): void
    {
        if ($product->image_source !== 'tenant_upload') {
            return;
        }

        $prefix = "tenant-products/{$product->tenant_id}/";
        $disk = Storage::disk('local');

        foreach ([$product->image_path, $product->image_thumb_path] as $path) {
            if (is_string($path) && str_starts_with($path, $prefix) && $disk->exists($path)) {
                $disk->delete($path);
            }
        }
    }
}
