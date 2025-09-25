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
     * @param string $key The cache key to store messages under
     * @param int|null $ttl Optional TTL in seconds for the cache
     */
    public function __construct(
        protected CacheInterface $cache,
        protected string $key = 'cortex:memory:messages',
        protected ?int $ttl = null,
    ) {}

    public function getMessages(): MessageCollection
    {
        /** @var MessageCollection|null $messages */
        $messages = $this->cache->get($this->key);

        return $messages ?? new MessageCollection();
    }

    public function addMessage(Message $message): void
    {
        $messages = $this->getMessages();
        $messages->add($message);

        $this->cache->set($this->key, $messages, $this->ttl);
    }

    public function addMessages(MessageCollection|array $messages): void
    {
        $existingMessages = $this->getMessages();
        $existingMessages->merge($messages);

        $this->cache->set($this->key, $existingMessages, $this->ttl);
    }

    public function setMessages(MessageCollection $messages): void
    {
        $this->cache->set($this->key, $messages, $this->ttl);
    }

    public function reset(): void
    {
        $this->cache->delete($this->key);
    }
}
