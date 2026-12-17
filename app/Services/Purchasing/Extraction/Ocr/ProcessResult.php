<?php

namespace App\Services\Purchasing\Extraction\Ocr;

final readonly class ProcessResult
{
    public function __construct(
        public bool $successful,
        public int $exitCode,
        public string $output = '',
        public string $errorOutput = '',
    ) {}
}
