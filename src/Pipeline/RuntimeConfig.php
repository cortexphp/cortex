<?php

declare(strict_types=1);

namespace Cortex\Pipeline;

use Closure;
use Illuminate\Support\Str;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
class RuntimeConfig implements Arrayable
{
    public string $runId;

    public function __construct(
        public Context $context = new Context(),
        public Metadata $metadata = new Metadata(),
        public StreamBuffer $stream = new StreamBuffer(),
        public ?Closure $streamCompleteCallback = null,
    ) {
        $this->runId = Str::uuid7()->toString();
    }

    /**
     * Register a callback to execute after stream is fully consumed.
     *
     * @param Closure(): void $callback
     */
    public function onStreamComplete(Closure $callback): void
    {
        $this->streamCompleteCallback = $callback;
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
}
