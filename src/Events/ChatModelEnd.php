<?php

declare(strict_types=1);

namespace Cortex\Events;

use Cortex\LLM\Contracts\LLM;
use Cortex\LLM\Data\ChatResult;
use Cortex\LLM\Data\ChatStreamResult;
use Cortex\Events\Contracts\ChatModelEvent;

readonly class ChatModelEnd implements ChatModelEvent
{
    public function __construct(
        public LLM $llm,
        public ChatResult|ChatStreamResult $result,
    ) {}

    public function eventId(): string
    {
        return 'chat_model.end';
    }

    public function toArray(): array
    {
        return [];
    }
}
