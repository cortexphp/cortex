<?php

declare(strict_types=1);

namespace Cortex\Events\Contracts;

use Cortex\Agents\Agent;

interface AgentEvent extends CortexEvent
{
    public Agent $agent { get; }
}
