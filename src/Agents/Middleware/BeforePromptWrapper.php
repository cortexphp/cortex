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
use Cortex\Support\Events\InternalEventDispatcher;
use Cortex\Agents\Contracts\BeforePromptMiddleware;

/**
 * Wrapper that delegates to beforePrompt() if it exists, otherwise handlePipeable().
 * Used when middleware implements multiple middleware interfaces.
 */
class BeforePromptWrapper implements BeforePromptMiddleware
{
    use CanPipe;

    public function __construct(
        protected BeforePromptMiddleware $middleware,
    ) {}

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        InternalEventDispatcher::instance()->dispatch(new MiddlewareStart($this->middleware, $config, 'beforePrompt'));

        try {
            $result = $this->middleware->beforePrompt($payload, $config, $next);
        } catch (Throwable $e) {
            InternalEventDispatcher::instance()->dispatch(new MiddlewareError($this->middleware, $config, 'beforePrompt', $e));

            throw $e;
        }

        InternalEventDispatcher::instance()->dispatch(new MiddlewareEnd($this->middleware, $config, 'beforePrompt'));

        return $result;
    }

    public function beforePrompt(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        return $this->handlePipeable($payload, $config, $next);
    }
}
