<?php

declare(strict_types=1);

namespace Cortex\Memory;

use Cortex\LLM\Contracts\LLM;
use Cortex\Contracts\ChatMemory;
use Cortex\LLM\Contracts\Message;
use Cortex\Memory\Contracts\Store;
use Cortex\Memory\Stores\InMemoryStore;
use Cortex\LLM\Data\Messages\UserMessage;
use Cortex\LLM\Data\Messages\MessageCollection;
use Cortex\LLM\Data\Messages\MessagePlaceholder;
use Cortex\Prompts\Templates\ChatPromptTemplate;

class ChatSummaryMemory implements ChatMemory
{
    /**
     * @var array<string, mixed>
     */
    protected array $variables = [];

    /**
     * @param LLM $llm The LLM to use for summarization
     * @param Store $store The store to use for message persistence
     * @param int|null $summariseAfter The number of messages after which to summarize
     */
    public function __construct(
        protected LLM $llm,
        protected Store $store = new InMemoryStore(),
        protected ?int $summariseAfter = null,
    ) {}

    /**
     * Get the prompt for summarising the chat.
     */
    public function prompt(): ChatPromptTemplate
    {
        return new ChatPromptTemplate([
            new MessagePlaceholder('history'),
            new UserMessage('Distill the above chat messages into a single summary message. Include as many specific details as you can.'),
        ]);
    }

    /**
     * Add a message to the memory.
     */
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

    /**
     * Get the messages from memory.
     */
    public function getMessages(): MessageCollection
    {
        $messages = $this->store->getMessages();

        if ($messages->count() <= $this->summariseAfter) {
            return $messages;
        }

        /** @var \Cortex\LLM\Data\ChatResult $result */
        $result = $this->prompt()->pipe($this->llm)->invoke([
            'history' => $messages,
        ]);

        return new MessageCollection([$result->generation->message]);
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
}
