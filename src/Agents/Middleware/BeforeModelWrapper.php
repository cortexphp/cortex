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
use Cortex\Agents\Contracts\BeforeModelMiddleware;
use Cortex\Support\Events\InternalEventDispatcher;

/**
 * Wrapper that delegates to beforeModel() if it exists, otherwise handlePipeable().
 * Used when middleware implements both BeforeModelMiddleware and AfterModelMiddleware.
 */
class BeforeModelWrapper implements BeforeModelMiddleware
{
    use CanPipe;

    public function __construct(
        protected BeforeModelMiddleware $middleware,
    ) {}

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        InternalEventDispatcher::instance()->dispatch(new MiddlewareStart($this->middleware, $config, 'beforeModel'));

        try {
            $result = $this->middleware->beforeModel($payload, $config, $next);
        } catch (Throwable $e) {
            InternalEventDispatcher::instance()->dispatch(new MiddlewareError($this->middleware, $config, 'beforeModel', $e));

            throw $e;
        }

        InternalEventDispatcher::instance()->dispatch(new MiddlewareEnd($this->middleware, $config, 'beforeModel'));

        return $result;
    }

    public function beforeModel(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        return $this->handlePipeable($payload, $config, $next);
    }
}
