<?php

declare(strict_types=1);

namespace Cortex\Events;

use Cortex\Pipeline\RuntimeConfig;
use Cortex\LLM\Data\ChatGenerationChunk;
use Cortex\Events\Contracts\RuntimeConfigEvent;

readonly class RuntimeConfigStreamChunk implements RuntimeConfigEvent
{
    public function __construct(
        public RuntimeConfig $config,
        public ChatGenerationChunk $chunk,
    ) {}

    public function eventId(): string
    {
        return 'runtime_config.stream_chunk';
    }

    public function toArray(): array
    {
        return [];
    }
}
