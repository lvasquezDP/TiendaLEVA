<?php

namespace App\Services\Purchasing\Extraction\Ocr;

use Symfony\Component\Process\Process;
use Throwable;

class SymfonyProcessRunner implements ProcessRunner
{
    public function run(array $command, int $timeout = 120): ProcessResult
    {
        try {
            $process = new Process($command);
            $process->setTimeout($timeout);
            $process->run();

            return new ProcessResult(
                successful: $process->isSuccessful(),
                exitCode: $process->getExitCode() ?? 1,
                output: $process->getOutput(),
                errorOutput: $process->getErrorOutput(),
            );
        } catch (Throwable $exception) {
            return new ProcessResult(
                successful: false,
                exitCode: 127,
                output: '',
                errorOutput: $exception->getMessage(),
            );
        }
    }
}
