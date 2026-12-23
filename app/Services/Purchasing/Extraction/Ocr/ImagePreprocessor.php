<?php

namespace App\Services\Purchasing\Extraction\Ocr;

use Throwable;

/**
 * Prepara fotografías de tickets para Tesseract:
 * - recorta el área blanca del papel sobre fondos oscuros,
 * - elimina tinta azul/bolígrafo (incluyendo el contorno de los trazos),
 * - convierte a escala de grises y escala a un ancho legible.
 *
 * Si el archivo no es una imagen válida (por ejemplo en tests) no hace cambios.
 */
class ImagePreprocessor
{
    public function prepare(string $path): bool
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagecrop')) {
            return false;
        }

        if (! is_file($path) || filesize($path) === 0) {
            return false;
        }

        $source = null;
        $crop = null;
        $gray = null;
        $scaled = null;

        try {
            $contents = file_get_contents($path);

            if (! is_string($contents) || $contents === '') {
                return false;
            }

            $source = @imagecreatefromstring($contents);

            if (! $source instanceof \GdImage) {
                return false;
            }

            $source = $this->applyExifOrientation($source, $path);
            $region = $this->detectDocumentRegion($source);

            if ($region !== null) {
                $crop = imagecrop($source, $region);
            }

            if (! $crop instanceof \GdImage) {
                $crop = $source;
            }

            $gray = $this->toCleanGrayscale($crop);
            $scaled = $this->scaleForOcr($gray);

            return $this->write($scaled, $path);
        } catch (Throwable) {
            return false;
        } finally {
            $destroyed = [];

            foreach ([$scaled, $gray, $crop, $source] as $image) {
                if ($image instanceof \GdImage) {
                    $id = spl_object_id($image);

                    if (! isset($destroyed[$id])) {
                        $destroyed[$id] = true;
                        imagedestroy($image);
                    }
                }
            }
        }
    }

    private function applyExifOrientation(\GdImage $image, string $path): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $orientation = 1;

        try {
            $exif = @exif_read_data($path);
            $orientation = (int) ($exif['Orientation'] ?? 1);
        } catch (Throwable) {
            $orientation = 1;
        }

        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        if (! $rotated instanceof \GdImage) {
            return $image;
        }

        imagedestroy($image);

        return $rotated;
    }

    /**
     * @return array{x: int, y: int, width: int, height: int}|null
     */
    private function detectDocumentRegion(\GdImage $image): ?array
    {
        $width = imagesx($image);
        $height = imagesy($image);

        if ($width < 80 || $height < 80) {
            return null;
        }

        $scale = min(1.0, 360 / $width);
        $smallWidth = max(1, (int) round($width * $scale));
        $smallHeight = max(1, (int) round($height * $scale));
        $small = imagescale($image, $smallWidth, $smallHeight);

        if (! $small instanceof \GdImage) {
            return null;
        }

        try {
            imagefilter($small, IMG_FILTER_GRAYSCALE);
            $rowCounts = array_fill(0, $smallHeight, 0);

            for ($y = 0; $y < $smallHeight; $y++) {
                for ($x = 0; $x < $smallWidth; $x++) {
                    $rgb = imagecolorat($small, $x, $y);
                    $luma = ($rgb >> 8) & 0xFF;

                    if ($luma > 135) {
                        $rowCounts[$y]++;
                    }
                }
            }

            $minRow = max(2, (int) floor($smallWidth * 0.05));
            $runs = [];
            $start = null;

            for ($y = 0; $y <= $smallHeight; $y++) {
                $bright = $y < $smallHeight && $rowCounts[$y] >= $minRow;

                if ($bright && $start === null) {
                    $start = $y;
                }

                if (! $bright && $start !== null) {
                    $runs[] = [$start, $y - 1];
                    $start = null;
                }
            }

            $merged = [];
            $maxGap = max(2, (int) floor($smallHeight * 0.012));

            foreach ($runs as $run) {
                $lastIndex = count($merged) - 1;

                if ($lastIndex >= 0 && ($run[0] - $merged[$lastIndex][1]) <= $maxGap) {
                    $merged[$lastIndex][1] = $run[1];
                } else {
                    $merged[] = $run;
                }
            }

            usort($merged, fn (array $a, array $b): int => ($b[1] - $b[0]) <=> ($a[1] - $a[0]));
            $band = $merged[0] ?? null;

            if ($band === null) {
                return null;
            }

            [$top, $bottom] = $band;
            $bandHeight = $bottom - $top + 1;

            if ($bandHeight < (int) floor($smallHeight * 0.25)) {
                return null;
            }

            $columnCounts = array_fill(0, $smallWidth, 0);

            for ($y = $top; $y <= $bottom; $y++) {
                for ($x = 0; $x < $smallWidth; $x++) {
                    $rgb = imagecolorat($small, $x, $y);
                    $luma = ($rgb >> 8) & 0xFF;

                    if ($luma > 135) {
                        $columnCounts[$x]++;
                    }
                }
            }

            $minColumn = (int) floor($bandHeight * 0.25);
            $colRuns = [];
            $colStart = null;

            for ($x = 0; $x <= $smallWidth; $x++) {
                $bright = $x < $smallWidth && $columnCounts[$x] >= $minColumn;

                if ($bright && $colStart === null) {
                    $colStart = $x;
                }

                if (! $bright && $colStart !== null) {
                    $colRuns[] = [$colStart, $x - 1];
                    $colStart = null;
                }
            }

            usort($colRuns, fn (array $a, array $b): int => ($b[1] - $b[0]) <=> ($a[1] - $a[0]));
            $columnBand = $colRuns[0] ?? null;

            if ($columnBand === null) {
                return null;
            }

            [$left, $right] = $columnBand;
            $bandWidth = $right - $left + 1;

            if ($bandWidth < (int) floor($smallWidth * 0.15)) {
                return null;
            }

            $padX = (int) round($bandWidth * 0.06);
            $padY = (int) round($bandHeight * 0.02);
            $x0 = max(0, (int) round(($left - $padX) / $scale));
            $y0 = max(0, (int) round(($top - $padY) / $scale));
            $x1 = min($width - 1, (int) round(($right + $padX) / $scale));
            $y1 = min($height - 1, (int) round(($bottom + $padY) / $scale));

            if ($x1 <= $x0 || $y1 <= $y0) {
                return null;
            }

            return [
                'x' => $x0,
                'y' => $y0,
                'width' => $x1 - $x0 + 1,
                'height' => $y1 - $y0 + 1,
            ];
        } finally {
            imagedestroy($small);
        }
    }

    private function toCleanGrayscale(\GdImage $image): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $gray = imagecreatetruecolor($width, $height);

        if (! $gray instanceof \GdImage) {
            return $image;
        }

        $penPixels = [];
        $white = imagecolorallocate($gray, 255, 255, 255);

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $rgb = imagecolorat($image, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $isPen = ($b - $r) > 8 && $b > 18 && $b >= $g;
                $luma = (int) round(0.299 * $r + 0.587 * $g + 0.114 * $b);

                if ($isPen) {
                    $penPixels[] = [$x, $y];
                    $luma = 255;
                }

                imagesetpixel($gray, $x, $y, imagecolorallocate($gray, $luma, $luma, $luma));
            }
        }

        // Dilata ligeramente los trazos azules para eliminar también su contorno oscuro.
        $radius = 2;

        foreach ($penPixels as [$px, $py]) {
            imagefilledrectangle(
                $gray,
                max(0, $px - $radius),
                max(0, $py - $radius),
                min($width - 1, $px + $radius),
                min($height - 1, $py + $radius),
                $white,
            );
        }

        return $gray;
    }

    private function scaleForOcr(\GdImage $image): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);

        if ($width <= 0 || $height <= 0) {
            return $image;
        }

        if ($width < 1050) {
            $factor = min(3.5, 1050 / $width);
        } elseif ($width > 1500) {
            $factor = 1500 / $width;
        } else {
            $factor = 1.0;
        }

        if (abs($factor - 1.0) < 0.01) {
            return $image;
        }

        $targetWidth = max(1, (int) round($width * $factor));
        $targetHeight = max(1, (int) round($height * $factor));
        $scaled = imagescale($image, $targetWidth, $targetHeight, IMG_BICUBIC);

        return $scaled instanceof \GdImage ? $scaled : $image;
    }

    private function write(\GdImage $image, string $path): bool
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $temporary = $path.'.prepared';

        $written = match ($extension) {
            'jpg', 'jpeg' => imagejpeg($image, $temporary, 92),
            'webp' => function_exists('imagewebp') && imagewebp($image, $temporary, 92),
            default => imagepng($image, $temporary),
        };

        if (! $written || ! is_file($temporary)) {
            @unlink($temporary);

            return false;
        }

        if (! @rename($temporary, $path)) {
            @unlink($temporary);

            return false;
        }

        return true;
    }
}
