<?php

declare(strict_types=1);

namespace Cortex\Agents\Middleware;

use Closure;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Cortex\Agents\Contracts\BeforeModelMiddleware;

/**
 * Wrapper class that wraps a closure and implements BeforeModelMiddleware.
 * Ensures RuntimeConfig is passed as the second parameter to the closure.
 */
class BeforeModelClosureMiddleware implements BeforeModelMiddleware
{
    use CanPipe;

    public function __construct(
        protected Closure $closure,
    ) {}

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        return ($this->closure)($payload, $config, $next);
    }

    public function beforeModel(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        return $this->handlePipeable($payload, $config, $next);
    }
}
