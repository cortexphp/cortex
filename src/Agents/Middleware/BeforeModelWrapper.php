<?php

declare(strict_types=1);

namespace Cortex\Agents\Middleware;

use Closure;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Cortex\Agents\Contracts\BeforeModelMiddleware;
use Cortex\Agents\Contracts\Middleware;

/**
 * Wrapper that delegates to beforeModel() if it exists, otherwise handlePipeable().
 * Used when middleware implements both BeforeModelMiddleware and AfterModelMiddleware.
 */
class BeforeModelWrapper implements BeforeModelMiddleware
{
    use CanPipe;

    public function __construct(
        protected Middleware $middleware,
    ) {}

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        /** @var BeforeModelMiddleware $middleware */
        $middleware = $this->middleware;

        return $middleware->beforeModel($payload, $config, $next);
    }

    public function beforeModel(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        return $this->handlePipeable($payload, $config, $next);
    }
}

