<?php

declare(strict_types=1);

namespace Cortex\Events;

use Cortex\Pipeline\RuntimeConfig;
use Cortex\LLM\Data\Messages\ToolMessage;
use Cortex\Events\Contracts\ToolCallEvent;

readonly class ToolCallEnd implements ToolCallEvent
{
    public function __construct(
        public ToolMessage $toolMessage,
        public ?RuntimeConfig $config = null,
    ) {}

    public function eventId(): string
    {
        return 'tool_call.end';
    }

    public function toArray(): array
    {
        return [
            'run_id' => $this->config?->runId,
            'thread_id' => $this->config?->threadId,
            'tool_message' => $this->toolMessage->toArray(),
        ];
    }
}
