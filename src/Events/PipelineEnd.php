<?php

declare(strict_types=1);

namespace Cortex\Events;

use Cortex\Pipeline;
use Cortex\Pipeline\RuntimeConfig;

readonly class PipelineEnd
{
    public function __construct(
        public Pipeline $pipeline,
        public mixed $payload,
        public RuntimeConfig $config,
        public mixed $result,
    ) {}
}
