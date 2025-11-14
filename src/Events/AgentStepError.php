<?php

declare(strict_types=1);

namespace Cortex\Events;

use Throwable;
use Cortex\Agents\Agent;
use Cortex\Events\Contracts\AgentEvent;

readonly class AgentStepError implements AgentEvent
{
    public function __construct(
        public Agent $agent,
        public int $step,
        public Throwable $exception,
    ) {}
}
