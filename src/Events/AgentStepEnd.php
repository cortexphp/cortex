<?php

declare(strict_types=1);

namespace Cortex\Events;

use Cortex\Agents\Agent;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Events\Contracts\AgentEvent;

readonly class AgentStepEnd implements AgentEvent
{
    public function __construct(
        public Agent $agent,
        public ?RuntimeConfig $config = null,
    ) {}
}
