<?php

namespace App\Services\Catalog;

use InvalidArgumentException;

class ImageProcessor
{
    /**
     * @var array<string, string>
     */
    private const EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * Valida que el contenido sea una imagen raster soportada y genera una
     * miniatura JPEG cuadrada (con fondo blanco) sin recortar la proporción.
     *
     * @return array{extension: string, mime: string, width: int, height: int, thumb_bytes: string, checksum: string}
     */
    public function process(string $contents, int $maxDimension = 320): array
    {
        if ($contents === '') {
            throw new InvalidArgumentException('La imagen está vacía.');
        }

        $info = @getimagesizefromstring($contents);

        if ($info === false) {
            throw new InvalidArgumentException('El archivo no es una imagen válida.');
        }

        $mime = (string) ($info['mime'] ?? '');
        $extension = self::EXTENSIONS[$mime] ?? null;

        if ($extension === null) {
            throw new InvalidArgumentException('Formato de imagen no soportado. Usa JPG, PNG o WebP.');
        }

        $source = @imagecreatefromstring($contents);

        if ($source === false) {
            throw new InvalidArgumentException('No se pudo procesar la imagen.');
        }

        $width = imagesx($source);
        $height = imagesy($source);

        if ($width <= 0 || $height <= 0) {
            imagedestroy($source);

            throw new InvalidArgumentException('La imagen no tiene dimensiones válidas.');
        }

        $maxDimension = max(64, min(1024, $maxDimension));
        $scale = min(1, $maxDimension / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        $thumb = imagecreatetruecolor($targetWidth, $targetHeight);
        $white = imagecolorallocate($thumb, 255, 255, 255);
        imagefill($thumb, 0, 0, $white);
        imagecopyresampled($thumb, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        ob_start();
        imagejpeg($thumb, null, 82);
        $thumbBytes = (string) ob_get_clean();

        imagedestroy($thumb);
        imagedestroy($source);

        return [
            'extension' => $extension,
            'mime' => $mime,
            'width' => $width,
            'height' => $height,
            'thumb_bytes' => $thumbBytes,
            'checksum' => hash('sha256', $contents),
        ];
    }

    public function mimeFromExtension(string $extension): string
    {
        return match (strtolower($extension)) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };
    }
}
