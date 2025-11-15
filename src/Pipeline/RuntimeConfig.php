<?php

declare(strict_types=1);

namespace Cortex\Pipeline;

use Illuminate\Support\Str;
use Cortex\Agents\Data\Step;
use Illuminate\Support\Collection;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
readonly class RuntimeConfig implements Arrayable
{
    public string $runId;

    public function __construct(
        public Context $context = new Context(),
        public Metadata $metadata = new Metadata(),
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
