<?php

declare(strict_types=1);

namespace Cortex\Pipeline;

use Closure;
use Throwable;
use Illuminate\Support\Str;
use Cortex\Memory\Contracts\Store;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\Events\RuntimeConfigStreamChunk;
use Cortex\Support\Traits\DispatchesEvents;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Traits\Conditionable;
use Cortex\Events\Contracts\RuntimeConfigEvent;

/**
 * @implements Arrayable<string, mixed>
 */
class RuntimeConfig implements Arrayable
{
    use Conditionable;
    use DispatchesEvents;

    public string $threadId;

    public string $runId;

    public bool $streaming = false;

    /**
     * @param Closure(string $threadId): Store|null $storeFactory Factory to create stores for the given threadId
     */
    public function __construct(
        public Context $context = new Context(),
        public Metadata $metadata = new Metadata(),
        public StreamBuffer $stream = new StreamBuffer(),
        public ?Throwable $exception = null,
        ?string $threadId = null,
        public ?Closure $storeFactory = null,
    ) {
        $this->runId = Str::uuid7()->toString();
        $this->threadId = $threadId ?? Str::uuid7()->toString();
    }

    public function onStreamChunk(Closure $listener, bool $once = true): self
    {
        return $this->on(RuntimeConfigStreamChunk::class, $listener, $once);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'run_id' => $this->runId,
            'thread_id' => $this->threadId,
            'context' => $this->context->toArray(),
            'metadata' => $this->metadata->toArray(),
        ];
    }

    protected function eventBelongsToThisInstance(object $event): bool
    {
        return $event instanceof RuntimeConfigEvent && $event->config->runId === $this->runId;
    }

    public function setStreaming(bool $streaming = true): self
    {
        $this->streaming = $streaming;

        return $this;
    }

    public function setException(Throwable $exception): self
    {
        $this->exception = $exception;

        return $this;
    }

    /**
     * Push a chunk to the stream when streaming, otherwise call the provided callback.
     */
    public function pushChunkWhenStreaming(
        ChatGenerationChunk $chunk,
        callable $whenNotStreaming,
    ): self {
        return $this->when(
            $this->streaming,
            fn() => $this->stream->push($chunk),
            $whenNotStreaming,
        );
    }
}
