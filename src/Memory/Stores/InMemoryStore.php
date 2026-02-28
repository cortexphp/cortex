<?php

declare(strict_types=1);

namespace Cortex\Memory\Stores;

use Cortex\LLM\Contracts\Message;
use Cortex\Memory\Contracts\Store;
use Cortex\LLM\Data\Messages\MessageCollection;

class InMemoryStore implements Store
{
    public function __construct(
        protected string $threadId,
        protected MessageCollection $messages = new MessageCollection(),
    ) {}

    public function getMessages(): MessageCollection
    {
        return $this->messages;
    }

    public function addMessage(Message $message): void
    {
        $this->messages->add($message);
    }

    public function addMessages(MessageCollection|array $messages): void
    {
        $this->messages->merge($messages);
    }

    public function setMessages(MessageCollection $messages): void
    {
        $this->messages = $messages;
    }

    public function reset(): void
    {
        $this->messages = new MessageCollection();
    }

    public function getThreadId(): string
    {
        return $this->threadId;
    }

    public function setThreadId(string $threadId): void
    {
        $this->threadId = $threadId;
    }
}
