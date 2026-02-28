<?php

declare(strict_types=1);

namespace Cortex\Events;

use Closure;
use Throwable;
use Cortex\Pipeline;
use Cortex\Contracts\Pipeable;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Events\Contracts\StageEvent;

readonly class StageError implements StageEvent
{
    public function __construct(
        public Pipeline $pipeline,
        public Pipeable|Closure $stage,
        public mixed $payload,
        public RuntimeConfig $config,
        public Throwable $exception,
    ) {}

    public function eventId(): string
    {
        return 'stage.error';
    }

    public function toArray(): array
    {
        return [];
    }
}
