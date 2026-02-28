<?php

declare(strict_types=1);

namespace Cortex\Events;

use Cortex\LLM\Data\ToolCall;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Events\Contracts\ToolCallEvent;

readonly class ToolCallStart implements ToolCallEvent
{
    public function __construct(
        public ToolCall $toolCall,
        public ?RuntimeConfig $config = null,
    ) {}

    public function eventId(): string
    {
        return 'tool_call.start';
    }

    public function toArray(): array
    {
        return [
            'run_id' => $this->config?->runId,
            'thread_id' => $this->config?->threadId,
            'tool_call' => $this->toolCall->toArray(),
        ];
    }
}
