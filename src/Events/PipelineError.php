<?php

declare(strict_types=1);

namespace Cortex\Events;

use Throwable;
use Cortex\Pipeline;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Events\Contracts\PipelineEvent;

readonly class PipelineError implements PipelineEvent
{
    public function __construct(
        public Pipeline $pipeline,
        public mixed $payload,
        public RuntimeConfig $config,
        public Throwable $exception,
    ) {}

    public function eventId(): string
    {
        return 'pipeline.error';
    }

    public function toArray(): array
    {
        return [];
    }
}
