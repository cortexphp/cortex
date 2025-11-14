<?php

declare(strict_types=1);

namespace Cortex\Agents\Stages;

use Closure;
use Cortex\Contracts\Pipeable;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Cortex\Support\Traits\DispatchesEvents;

class DispatchEvent implements Pipeable
{
    use CanPipe;
    use DispatchesEvents;

    public function __construct(
        protected object $event,
    ) {}

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        $this->dispatchEvent($this->event);

        return $next($payload, $config);
    }

    protected function eventBelongsToThisInstance(object $event): bool
    {
        return $event === $this->event;
    }
}
