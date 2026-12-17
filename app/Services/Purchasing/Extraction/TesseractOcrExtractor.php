<?php

namespace App\Services\Purchasing\Extraction;

use App\Enums\SupplierDocumentSource;
use App\Models\SupplierDocument;
use App\Services\Purchasing\Extraction\Ocr\ProcessResult;
use App\Services\Purchasing\Extraction\Ocr\ProcessRunner;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Lector local de PDF/fotos con poppler (pdftotext/pdftoppm) y Tesseract.
 */
class TesseractOcrExtractor implements InvoiceExtractor
{
    public function __construct(
        private readonly ProcessRunner $runner,
        private readonly OcrInvoiceTextParser $parser,
    ) {}

    public function name(): string
    {
        return 'tesseract';
    }

    public function supports(SupplierDocument $document): bool
    {
        return in_array($document->source, [SupplierDocumentSource::Pdf, SupplierDocumentSource::Image], true);
    }

    public function extract(SupplierDocument $document): ExtractedInvoice
    {
        $disk = Storage::disk((string) config('purchasing.disk', 'local'));
        $contents = $disk->get($document->file_path);

        if (! is_string($contents) || trim($contents) === '') {
            throw new RuntimeException('No se pudo leer el archivo de la factura.');
        }

        $tempDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'tiendaleva-ocr-'.Str::uuid()->toString();

        if (! @mkdir($tempDirectory, 0700, true) && ! is_dir($tempDirectory)) {
            throw new RuntimeException('No se pudo preparar el directorio temporal para el OCR.');
        }

        try {
            $isPdf = $document->source === SupplierDocumentSource::Pdf;
            $extension = $isPdf ? 'pdf' : $this->imageExtension($document);
            $sourcePath = $tempDirectory.DIRECTORY_SEPARATOR.'documento.'.$extension;

            if (file_put_contents($sourcePath, $contents) === false) {
                throw new RuntimeException('No se pudo preparar el archivo para el OCR.');
            }

            $text = $isPdf
                ? $this->extractPdfText($sourcePath, $tempDirectory)
                : $this->extractImageText($sourcePath);

            $text = trim(str_replace("\f", "\n", $text));

            if ($text === '') {
                throw new RuntimeException(
                    'No se detectó texto en el documento. Intenta con una imagen más nítida o sube el XML CFDI.'
                );
            }

            return $this->parser->parse($text);
        } finally {
            File::deleteDirectory($tempDirectory);
        }
    }

    private function extractPdfText(string $pdfPath, string $tempDirectory): string
    {
        $config = (array) config('purchasing.ocr', []);
        $timeout = $this->timeout($config);
        $binaries = (array) ($config['binaries'] ?? []);

        $pdfText = $this->runBinary((string) ($binaries['pdftotext'] ?? 'pdftotext'), [
            '-layout',
            $pdfPath,
            '-',
        ], $timeout);

        if ($pdfText->successful) {
            $plain = trim(str_replace("\f", "\n", $pdfText->output));
            $compact = preg_replace('/\s+/u', '', $plain) ?? '';

            if (mb_strlen($compact) >= 20) {
                return $plain;
            }
        }

        $prefix = $tempDirectory.DIRECTORY_SEPARATOR.'pagina';
        $dpi = max(72, (int) ($config['pdf_dpi'] ?? 200));

        $rendered = $this->runBinary((string) ($binaries['pdftoppm'] ?? 'pdftoppm'), [
            '-png',
            '-r',
            (string) $dpi,
            $pdfPath,
            $prefix,
        ], $timeout);

        if (! $rendered->successful) {
            throw new RuntimeException(
                'No se pudo preparar el PDF para OCR. Verifica que el archivo no esté dañado o sube una foto del ticket.'
            );
        }

        $pages = glob($prefix.'*.png') ?: [];
        sort($pages, SORT_NATURAL);

        if ($pages === []) {
            throw new RuntimeException('No se pudieron obtener imágenes del PDF para aplicar OCR.');
        }

        $texts = [];

        foreach ($pages as $page) {
            $pageResult = $this->runTesseract($page, $config, $timeout);

            if ($pageResult->successful && trim($pageResult->output) !== '') {
                $texts[] = trim($pageResult->output);
            }
        }

        if ($texts === []) {
            throw new RuntimeException(
                'No se pudo leer el PDF con Tesseract. Verifica que el OCR local esté instalado o intenta con una foto más nítida.'
            );
        }

        return implode("\n\n", $texts);
    }

    private function extractImageText(string $imagePath): string
    {
        $config = (array) config('purchasing.ocr', []);
        $result = $this->runTesseract($imagePath, $config, $this->timeout($config));

        if (! $result->successful) {
            throw new RuntimeException(
                'No se pudo leer la imagen con Tesseract. Verifica que el OCR local esté instalado o intenta con una foto más nítida.'
            );
        }

        return $result->output;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function runTesseract(string $inputPath, array $config, int $timeout): ProcessResult
    {
        $binaries = (array) ($config['binaries'] ?? []);
        $languages = trim((string) ($config['languages'] ?? 'spa+eng')) ?: 'spa+eng';
        $psm = (int) ($config['psm'] ?? 6);
        $arguments = [$inputPath, 'stdout', '-l', $languages];

        if ($psm > 0) {
            $arguments[] = '--psm';
            $arguments[] = (string) $psm;
        }

        return $this->runBinary((string) ($binaries['tesseract'] ?? 'tesseract'), $arguments, $timeout);
    }

    /**
     * @param  array<int, string>  $arguments
     */
    private function runBinary(string $binary, array $arguments, int $timeout): ProcessResult
    {
        return $this->runner->run(array_merge([$binary], $arguments), $timeout);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function timeout(array $config): int
    {
        return max(10, (int) ($config['timeout'] ?? 120));
    }

    private function imageExtension(SupplierDocument $document): string
    {
        $extension = strtolower(pathinfo($document->original_name, PATHINFO_EXTENSION));

        if (in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'bmp', 'tif', 'tiff'], true)) {
            return $extension;
        }

        return match ($document->mime_type) {
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            'image/bmp' => 'bmp',
            'image/tiff' => 'tiff',
            default => 'png',
        };
    }
}
