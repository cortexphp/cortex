<?php

declare(strict_types=1);

namespace Cortex\Contracts;

use Cortex\LLM\Contracts\Message;
use Cortex\LLM\Data\Messages\MessageCollection;

interface ChatMemory
{
    /**
     * Get the messages from the memory instance.
     */
    public function getMessages(): MessageCollection;

    /**
     * Add a message to the memory instance.
     */
    public function addMessage(Message $message): void;

    /**
     * Add multiple messages to the memory instance.
     *
     * @param \Cortex\LLM\Data\Messages\MessageCollection|array<int, \Cortex\LLM\Contracts\Message> $messages
     */
    public function addMessages(MessageCollection|array $messages): void;

    /**
     * Set the messages in the memory instance.
     */
    public function setMessages(MessageCollection $messages): static;

    /**
     * Set the variables for the memory instance.
     *
     * @param array<string, mixed> $variables
     */
    public function setVariables(array $variables): static;

    /**
     * Get the variables from the memory instance.
     *
     * @return array<string, mixed>
     */
    public function getVariables(): array;

    /**
     * Get the thread ID for this memory instance.
     * Delegates to the underlying store - the store is the source of truth for threadId.
     */
    public function getThreadId(): string;

    /**
     * Set the thread ID for this memory instance.
     */
    public function setThreadId(string $threadId): static;
}
