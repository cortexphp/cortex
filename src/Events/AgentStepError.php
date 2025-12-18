<?php

declare(strict_types=1);

namespace Cortex\Events;

use Throwable;
use Cortex\Agents\Agent;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Events\Contracts\AgentEvent;

readonly class AgentStepError implements AgentEvent
{
    public function __construct(
        public Agent $agent,
        public Throwable $exception,
        public ?RuntimeConfig $config = null,
    ) {}
}
