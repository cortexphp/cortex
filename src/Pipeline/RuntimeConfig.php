<?php

declare(strict_types=1);

namespace Cortex\Pipeline;

use Closure;
use Throwable;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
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

    public Request $request;

    /**
     * @var Closure(\Cortex\LLM\Contracts\LLM): \Cortex\LLM\Contracts\LLM|null
     */
    protected ?Closure $llmConfigurator = null;

    /**
     * Whether the LLM configurator should be cleared after first use.
     */
    protected bool $llmConfiguratorOnce = false;

    /**
     * @param Closure(string $threadId): Store|null $storeFactory Factory to create stores for the given threadId
     * @param array<int, \Cortex\LLM\Contracts\Tool|\Closure|string> $tools
     */
    public function __construct(
        public Context $context = new Context(),
        public Metadata $metadata = new Metadata(),
        public State $state = new State(),
        public StreamBuffer $stream = new StreamBuffer(),
        public array $tools = [],
        public ?Throwable $exception = null,
        ?string $threadId = null,
        ?string $runId = null,
        public ?Closure $storeFactory = null,
    ) {
        $this->runId = $runId ?? Str::uuid7()->toString();
        $this->threadId = $threadId ?? Str::uuid7()->toString();
        $this->request = Request::capture();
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

    /**
     * Configure the LLM instance with a closure that receives the LLM and returns a modified version.
     * This allows middleware to dynamically adjust LLM parameters before invocation.
     *
     * Example:
     * ```php
     * // Configure for all subsequent LLM calls
     * $config->configureLLM(function (LLM $llm) {
     *     return $llm->withTemperature(0.7)->withMaxTokens(1000);
     * });
     *
     * // Configure only for the next LLM call
     * $config->configureLLM(function (LLM $llm) {
     *     return $llm->withTemperature(0.9);
     * }, once: true);
     * ```
     *
     * @param Closure(\Cortex\LLM\Contracts\LLM): \Cortex\LLM\Contracts\LLM $configurator
     * @param bool $once If true, the configurator will be cleared after first use
     */
    public function configureLLM(Closure $configurator, bool $once = false): self
    {
        $this->llmConfigurator = $configurator;
        $this->llmConfiguratorOnce = $once;

        return $this;
    }

    /**
     * Get the LLM configurator closure if one has been set.
     *
     * @return null|Closure(\Cortex\LLM\Contracts\LLM): \Cortex\LLM\Contracts\LLM
     */
    public function getLLMConfigurator(): ?Closure
    {
        return $this->llmConfigurator;
    }

    /**
     * Check if the LLM configurator should be cleared after first use.
     */
    public function shouldClearLLMConfigurator(): bool
    {
        return $this->llmConfiguratorOnce;
    }

    /**
     * Clear the LLM configurator.
     */
    public function clearLLMConfigurator(): self
    {
        $this->llmConfigurator = null;
        $this->llmConfiguratorOnce = false;

        return $this;
    }
}
