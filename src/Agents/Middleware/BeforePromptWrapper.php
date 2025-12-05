<?php

declare(strict_types=1);

namespace Cortex\Agents\Middleware;

use Closure;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Cortex\Agents\Contracts\BeforePromptMiddleware;
use Cortex\Agents\Contracts\Middleware;

/**
 * Wrapper that delegates to beforePrompt() if it exists, otherwise handlePipeable().
 * Used when middleware implements multiple middleware interfaces.
 */
class BeforePromptWrapper implements BeforePromptMiddleware
{
    use CanPipe;

    public function __construct(
        protected Middleware $middleware,
    ) {}

    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        /** @var BeforePromptMiddleware $middleware */
        $middleware = $this->middleware;

        return $middleware->beforePrompt($payload, $config, $next);
    }

    public function beforePrompt(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        return $this->handlePipeable($payload, $config, $next);
    }
}

