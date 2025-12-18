<?php

declare(strict_types=1);

namespace Cortex\Events;

use Closure;
use Cortex\Pipeline;
use Cortex\Contracts\Pipeable;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Events\Contracts\StageEvent;

readonly class StageStart implements StageEvent
{
    public function __construct(
        public Pipeline $pipeline,
        public Pipeable|Closure $stage,
        public mixed $payload,
        public RuntimeConfig $config,
    ) {}
}
