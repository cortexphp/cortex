<?php

declare(strict_types=1);

namespace Cortex\Events;

use Throwable;
use Cortex\Pipeline;

readonly class PipelineError
{
    public function __construct(
        public Pipeline $pipeline,
        public mixed $payload,
        public Throwable $exception,
    ) {}
}
