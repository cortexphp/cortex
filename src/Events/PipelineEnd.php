<?php

declare(strict_types=1);

namespace Cortex\Events;

use Cortex\Pipeline;

readonly class PipelineEnd
{
    public function __construct(
        public Pipeline $pipeline,
        public mixed $payload,
        public mixed $result,
    ) {}
}
