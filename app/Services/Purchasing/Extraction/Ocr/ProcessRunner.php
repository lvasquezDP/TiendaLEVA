<?php

namespace App\Services\Purchasing\Extraction\Ocr;

interface ProcessRunner
{
    /**
     * @param  array<int, string>  $command
     */
    public function run(array $command, int $timeout = 120): ProcessResult;
}
