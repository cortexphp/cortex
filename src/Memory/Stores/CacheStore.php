<?php

declare(strict_types=1);

namespace Cortex\Memory\Stores;

use Cortex\LLM\Contracts\Message;
use Cortex\Memory\Contracts\Store;
use Psr\SimpleCache\CacheInterface;
use Cortex\LLM\Data\Messages\MessageCollection;

class CacheStore implements Store
{
    /**
     * @param CacheInterface $cache The PSR-16 cache implementation
     * @param string $threadId The thread ID to scope messages to a specific thread (required, immutable)
     * @param string $key The cache key prefix to store messages under
     * @param int|null $ttl Optional TTL in seconds for the cache
     */
    public function __construct(
        protected CacheInterface $cache,
        protected string $threadId,
        protected string $key = 'cortex:memory:messages',
        protected ?int $ttl = null,
    ) {}

    /**
     * Get the cache key with thread ID.
     */
    protected function getCacheKey(): string
    {
        return $this->key . ':thread:' . $this->threadId;
    }

    public function getMessages(): MessageCollection
    {
        /** @var MessageCollection|null $messages */
        $messages = $this->cache->get($this->getCacheKey());

        return $messages ?? new MessageCollection();
    }

    public function addMessage(Message $message): void
    {
        $messages = $this->getMessages();
        $messages->add($message);

        $this->cache->set($this->getCacheKey(), $messages, $this->ttl);
    }

    public function addMessages(MessageCollection|array $messages): void
    {
        $existingMessages = $this->getMessages();
        $existingMessages->merge($messages);

        $this->cache->set($this->getCacheKey(), $existingMessages, $this->ttl);
    }

    public function setMessages(MessageCollection $messages): void
    {
        $this->cache->set($this->getCacheKey(), $messages, $this->ttl);
    }

    public function reset(): void
    {
        $this->cache->delete($this->getCacheKey());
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
