<?php

declare(strict_types=1);

namespace Cortex\Events;

use Cortex\Agents\Agent;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Events\Contracts\AgentEvent;
use Cortex\LLM\Data\ChatGenerationChunk;

readonly class AgentStreamChunk implements AgentEvent
{
    public function __construct(
        public Agent $agent,
        public ChatGenerationChunk $chunk,
        public ?RuntimeConfig $config = null,
    ) {}
}
