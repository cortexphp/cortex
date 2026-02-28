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

    public function eventId(): string
    {
        return 'agent.stream_chunk';
    }

    public function toArray(): array
    {
        return [
            'agent' => $this->agent->getId(),
            // 'chunk' => $this->chunk->toArray(),
            // 'config' => $this->config->toArray(),
        ];
    }
}
