<?php

declare(strict_types=1);

namespace Cortex\Events;

use Cortex\Pipeline;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Events\Contracts\PipelineEvent;

readonly class PipelineStart implements PipelineEvent
{
    public function __construct(
        public Pipeline $pipeline,
        public mixed $payload,
        public RuntimeConfig $config,
    ) {}

    public function eventId(): string
    {
        return 'pipeline.start';
    }

    public function toArray(): array
    {
        return [];
    }
}
