<?php

declare(strict_types=1);

namespace Cortex\Events;

use Throwable;
use Cortex\Pipeline;
use Cortex\Pipeline\RuntimeConfig;

readonly class PipelineError
{
    public function __construct(
        public Pipeline $pipeline,
        public mixed $payload,
        public RuntimeConfig $config,
        public Throwable $exception,
    ) {}
}
