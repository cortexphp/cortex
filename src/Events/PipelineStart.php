<?php

declare(strict_types=1);

namespace Cortex\Events;

use Cortex\Pipeline;
use Cortex\Pipeline\RuntimeConfig;

readonly class PipelineStart
{
    public function __construct(
        public Pipeline $pipeline,
        public mixed $payload,
        public RuntimeConfig $config,
    ) {}
}
