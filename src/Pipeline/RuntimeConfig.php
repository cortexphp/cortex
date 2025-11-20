<?php

declare(strict_types=1);

namespace Cortex\Pipeline;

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
    ) {
        $this->runId = Str::uuid7()->toString();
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
