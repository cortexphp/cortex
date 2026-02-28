<?php

declare(strict_types=1);

namespace Cortex\Memory;

use Illuminate\Support\Str;
use Cortex\LLM\Contracts\Message;
use Cortex\Memory\Contracts\Store;
use Cortex\Memory\Stores\InMemoryStore;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\Contracts\ChatMemory as ChatMemoryContract;

class ChatMemory implements ChatMemoryContract
{
    /**
     * @var array<string, mixed>
     */
    protected array $variables = [];

    protected Store $store;

    /**
     * @param Store|null $store The store to use for message persistence (must have threadId)
     * @param int|null $limit The maximum number of messages to return
     */
    public function __construct(
        ?Store $store = null,
        protected ?int $limit = null,
    ) {
        // Create store if not provided (with auto-generated threadId)
        if ($store === null) {
            $store = new InMemoryStore(threadId: Str::uuid7()->toString());
        }

        $this->store = $store;
    }

    public function addMessage(Message $message): void
    {
        $this->store->addMessage($message);
    }

    /**
     * Add multiple messages to the memory.
     *
     * @param \Cortex\LLM\Data\Messages\MessageCollection|array<int, \Cortex\LLM\Contracts\Message> $messages
     */
    public function addMessages(MessageCollection|array $messages): void
    {
        $this->store->addMessages($messages);
    }

    public function getMessages(): MessageCollection
    {
        $messages = $this->store->getMessages()->replaceVariables($this->variables);

        if ($this->limit !== null) {
            return $messages->slice(-$this->limit)->values();
        }

        return $messages;
    }

    public function setMessages(MessageCollection $messages): static
    {
        $this->store->setMessages($messages);

        return $this;
    }

    /**
     * @param array<string, mixed> $variables
     */
    public function setVariables(array $variables): static
    {
        $this->variables = $variables;

        return $this;
    }

    /**
     * Get the variables from the memory.
     *
     * @return array<string, mixed>
     */
    public function getVariables(): array
    {
        return $this->variables;
    }

    public function reset(): void
    {
        $this->store->reset();
        $this->setVariables([]);
    }

    public function getThreadId(): string
    {
        return $this->store->getThreadId();
    }

    public function setThreadId(string $threadId): static
    {
        $this->store->setThreadId($threadId);

        return $this;
    }
}
