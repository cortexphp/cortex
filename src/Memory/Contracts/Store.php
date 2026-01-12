<?php

declare(strict_types=1);

namespace Cortex\Memory\Contracts;

use Cortex\LLM\Contracts\Message;
use Cortex\LLM\Data\Messages\MessageCollection;

interface Store
{
    /**
     * Get all messages from the store.
     */
    public function getMessages(): MessageCollection;

    /**
     * Add a message to the store.
     */
    public function addMessage(Message $message): void;

    /**
     * Add multiple messages to the store.
     *
     * @param \Cortex\LLM\Data\Messages\MessageCollection|array<int, \Cortex\LLM\Contracts\Message> $messages
     */
    public function addMessages(MessageCollection|array $messages): void;

    /**
     * Set the messages in the store.
     */
    public function setMessages(MessageCollection $messages): void;

    /**
     * Reset the store.
     */
    public function reset(): void;

    /**
     * Get the thread ID for this store.
     */
    public function getThreadId(): string;

    /**
     * Set the thread ID for this store.
     */
    public function setThreadId(string $threadId): void;
}
