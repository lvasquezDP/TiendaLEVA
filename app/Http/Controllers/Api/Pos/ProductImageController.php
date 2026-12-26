<?php

namespace App\Http\Controllers\Api\Pos;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Catalog\ProductImageService;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;

class ProductImageController extends Controller
{
    public function show(Request $request, string $product, ProductImageService $images): HttpResponse
    {
        /** @var Product|null $model */
        $model = Product::query()->where('uuid', $product)->first();

        if ($model === null) {
            abort(404);
        }

        $path = $images->attachmentPath($model, thumbnail: true);

        if ($path === null) {
            abort(404);
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($extension) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };

        return response(Storage::disk('local')->get($path), 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
