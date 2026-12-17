<?php

namespace Tests\Support;

use App\Services\Purchasing\Extraction\Ocr\ProcessResult;
use App\Services\Purchasing\Extraction\Ocr\ProcessRunner;
use Closure;

class FakeOcrProcessRunner implements ProcessRunner
{
    /** @var array<int, array<int, string>> */
    public array $commands = [];

    /** @var array<int, int> */
    public array $timeouts = [];

    private Closure $handler;

    /**
     * @param  callable(array<int, string>, int): ProcessResult  $handler
     */
    public function __construct(callable $handler)
    {
        $this->handler = Closure::fromCallable($handler);
    }

    public function run(array $command, int $timeout = 120): ProcessResult
    {
        $this->commands[] = $command;
        $this->timeouts[] = $timeout;

        return ($this->handler)($command, $timeout);
    }
}
