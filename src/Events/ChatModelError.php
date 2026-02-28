<?php

declare(strict_types=1);

namespace Cortex\Events;

use Throwable;
use Cortex\LLM\Contracts\LLM;
use Cortex\Events\Contracts\ChatModelEvent;

readonly class ChatModelError implements ChatModelEvent
{
    /**
     * @param array<string, mixed> $parameters
     */
    public function __construct(
        public LLM $llm,
        public array $parameters,
        public Throwable $exception,
    ) {}

    public function eventId(): string
    {
        return 'chat_model.error';
    }

    public function toArray(): array
    {
        return [];
    }
}
