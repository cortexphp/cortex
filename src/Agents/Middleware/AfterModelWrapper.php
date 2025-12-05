<?php

declare(strict_types=1);

namespace Cortex\Agents\Middleware;

use Closure;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Cortex\Agents\Contracts\AfterModelMiddleware;
use Cortex\Agents\Contracts\Middleware;

/**
 * Wrapper that delegates to afterModel() if it exists, otherwise handlePipeable().
 * Used when middleware implements both BeforeModelMiddleware and AfterModelMiddleware.
 */
class AfterModelWrapper implements AfterModelMiddleware
{
    use CanPipe;

    public function __construct(
        protected Middleware $middleware,
    ) {}

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        /** @var AfterModelMiddleware $middleware */
        $middleware = $this->middleware;

        return $middleware->afterModel($payload, $config, $next);
    }

    public function afterModel(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        return $this->handlePipeable($payload, $config, $next);
    }
}

