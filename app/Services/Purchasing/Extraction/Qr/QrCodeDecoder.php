<?php

namespace App\Services\Purchasing\Extraction\Qr;

use App\Services\Purchasing\Extraction\Ocr\ProcessRunner;
use Illuminate\Http\UploadedFile;
use RuntimeException;

class QrCodeDecoder
{
    public function __construct(private readonly ProcessRunner $runner) {}

    public function decode(UploadedFile $file): string
    {
        if (! (bool) config('purchasing.qr.enabled', true)) {
            throw new RuntimeException('La lectura de QR está deshabilitada en este entorno.');
        }

        $binary = (string) config('purchasing.qr.binaries.zbarimg', 'zbarimg');
        $timeout = max(5, (int) config('purchasing.qr.timeout', 30));
        $path = $file->getRealPath();

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('No se pudo leer la imagen del QR.');
        }

        $result = $this->runner->run([$binary, '--quiet', '--raw', $path], $timeout);

        if (! $result->successful) {
            throw new RuntimeException('No se pudo leer ningún código QR en la imagen. Verifica que el QR se vea completo y nítido.');
        }

        foreach (preg_split('/\R/', $result->output) ?: [] as $line) {
            $line = trim($line);

            if ($line !== '') {
                return $line;
            }
        }

        throw new RuntimeException('No se encontró un código QR legible en la imagen.');
    }
}
