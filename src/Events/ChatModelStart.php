<?php

declare(strict_types=1);

namespace Cortex\Events;

use Cortex\LLM\Contracts\LLM;
use Cortex\Events\Contracts\ChatModelEvent;
use Cortex\LLM\Data\Messages\MessageCollection;

readonly class ChatModelStart implements ChatModelEvent
{
    /**
     * @param array<string, mixed> $parameters
     */
    public function __construct(
        public LLM $llm,
        public MessageCollection $messages,
        public array $parameters = [],
    ) {}

    public function eventId(): string
    {
        return 'chat_model.start';
    }

    public function toArray(): array
    {
        return [
            'parameters' => $this->parameters,
        ];
    }
}
