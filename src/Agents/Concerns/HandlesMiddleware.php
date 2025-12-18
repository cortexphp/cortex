<?php

declare(strict_types=1);

namespace Cortex\Agents\Concerns;

use Cortex\Agents\Contracts\Middleware;
use Cortex\Agents\Middleware\AfterModelWrapper;
use Cortex\Agents\Middleware\BeforeModelWrapper;
use Cortex\Agents\Contracts\AfterModelMiddleware;
use Cortex\Agents\Middleware\BeforePromptWrapper;
use Cortex\Agents\Contracts\BeforeModelMiddleware;
use Cortex\Agents\Contracts\BeforePromptMiddleware;

trait HandlesMiddleware
{
    /**
     * Get the middleware of a specific type.
     * If middleware implements multiple middleware interfaces, wrap it appropriately
     * to delegate to the correct hook method (beforePrompt, beforeModel, or afterModel).
     *
     * @param class-string<\Cortex\Agents\Contracts\Middleware> $type
     *
     * @return array<int, \Cortex\Agents\Contracts\Middleware>
     */
    protected function getMiddleware(string $type): array
    {
        return array_map(
            function (Middleware $middleware) use ($type): Middleware {
                // Wrap all hook-based middleware to ensure hook methods are called
                if (! $this->isHookMiddlewareType($type)) {
                    return $middleware;
                }

                // If middleware implements multiple interfaces, wrap to delegate to correct hook
                // If it only implements one interface, still wrap to ensure hook method is called
                return $this->wrapMiddleware($middleware, $type);
            },
            array_filter($this->middleware, fn(Middleware $middleware): bool => $middleware instanceof $type),
        );
    }

    /**
     * Check if the given type is a hook-based middleware interface.
     *
     * @param class-string<\Cortex\Agents\Contracts\Middleware> $type
     */
    protected function isHookMiddlewareType(string $type): bool
    {
        return in_array($type, [
            BeforePromptMiddleware::class,
            BeforeModelMiddleware::class,
            AfterModelMiddleware::class,
        ], true);
    }

    /**
     * Wrap middleware to delegate to the appropriate hook method.
     */
    protected function wrapMiddleware(Middleware $middleware, string $type): Middleware
    {
        return match ($type) {
            BeforePromptMiddleware::class => new BeforePromptWrapper($middleware), // @phpstan-ignore argument.type
            BeforeModelMiddleware::class => new BeforeModelWrapper($middleware), // @phpstan-ignore argument.type
            AfterModelMiddleware::class => new AfterModelWrapper($middleware), // @phpstan-ignore argument.type
            default => $middleware,
        };
    }
}
