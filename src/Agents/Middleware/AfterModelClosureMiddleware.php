<?php

declare(strict_types=1);

namespace Cortex\Agents\Middleware;

use Closure;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Cortex\Agents\Contracts\AfterModelMiddleware;

/**
 * Wrapper class that wraps a closure and implements AfterModelMiddleware.
 * Ensures RuntimeConfig is passed as the second parameter to the closure.
 */
class AfterModelClosureMiddleware implements AfterModelMiddleware
{
    use CanPipe;

    public function __construct(
        protected Closure $closure,
    ) {}

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        return ($this->closure)($payload, $config, $next);
    }

    public function afterModel(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        return $this->handlePipeable($payload, $config, $next);
    }
}
