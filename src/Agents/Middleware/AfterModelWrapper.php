<?php

declare(strict_types=1);

namespace Cortex\Agents\Middleware;

use Closure;
use Throwable;
use Cortex\Events\MiddlewareEnd;
use Cortex\Events\MiddlewareError;
use Cortex\Events\MiddlewareStart;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Cortex\Agents\Contracts\AfterModelMiddleware;
use Cortex\Support\Events\InternalEventDispatcher;

/**
 * Wrapper that delegates to afterModel() if it exists, otherwise handlePipeable().
 * Used when middleware implements both BeforeModelMiddleware and AfterModelMiddleware.
 */
class AfterModelWrapper implements AfterModelMiddleware
{
    use CanPipe;

    public function __construct(
        protected AfterModelMiddleware $middleware,
    ) {}

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        InternalEventDispatcher::instance()->dispatch(new MiddlewareStart($this->middleware, $config, 'afterModel'));

        try {
            $result = $this->middleware->afterModel($payload, $config, $next);
        } catch (Throwable $e) {
            InternalEventDispatcher::instance()->dispatch(new MiddlewareError($this->middleware, $config, 'afterModel', $e));

            throw $e;
        }

        InternalEventDispatcher::instance()->dispatch(new MiddlewareEnd($this->middleware, $config, 'afterModel'));

        return $result;
    }

    public function afterModel(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        return $this->handlePipeable($payload, $config, $next);
    }
}
