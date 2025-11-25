<?php

declare(strict_types=1);

namespace Cortex\Pipeline;

use Closure;
use Illuminate\Support\Str;
use Cortex\Events\RuntimeConfigStreamChunk;
use Cortex\Support\Traits\DispatchesEvents;
use Illuminate\Contracts\Support\Arrayable;
use Cortex\Events\Contracts\RuntimeConfigEvent;

/**
 * @implements Arrayable<string, mixed>
 */
class RuntimeConfig implements Arrayable
{
    use DispatchesEvents;

    public string $runId;

    public function __construct(
        public Context $context = new Context(),
        public Metadata $metadata = new Metadata(),
        public StreamBuffer $stream = new StreamBuffer(),
    ) {
        $this->runId = Str::uuid7()->toString();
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
            'context' => $this->context->toArray(),
            'metadata' => $this->metadata->toArray(),
        ];
    }

    protected function eventBelongsToThisInstance(object $event): bool
    {
        return $event instanceof RuntimeConfigEvent && $event->config->runId === $this->runId;
    }
}
