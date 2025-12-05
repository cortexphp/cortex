<?php

declare(strict_types=1);

namespace Cortex\Agents\Middleware;

use Closure;
use Cortex\Pipeline\RuntimeConfig;
use Cortex\Support\Traits\CanPipe;
use Cortex\Agents\Contracts\Middleware;

/**
 * Abstract base class that provides default implementations for middleware hook methods.
 *
 * This class does not implement any middleware interfaces - consumers should implement
 * the interfaces they need (BeforePromptMiddleware, BeforeModelMiddleware, AfterModelMiddleware).
 * The hook methods provided here can be used to satisfy those interface requirements.
 *
 * Example - implementing a single interface:
 * ```php
 * class BeforePromptOnly extends AbstractMiddleware implements BeforePromptMiddleware
 * {
 *     // beforePrompt() is provided by AbstractMiddleware, delegates to handlePipeable()
 *     // Override if you need custom logic
 * }
 * ```
 *
 * Example - implementing multiple interfaces:
 * ```php
 * class MyMiddleware extends AbstractMiddleware
 *     implements BeforePromptMiddleware, BeforeModelMiddleware, AfterModelMiddleware
 * {
 *     public function beforePrompt(mixed $payload, RuntimeConfig $config, Closure $next): mixed
 *     {
 *         // Custom logic before prompt
 *         return $next($payload, $config);
 *     }
 *
 *     public function beforeModel(mixed $payload, RuntimeConfig $config, Closure $next): mixed
 *     {
 *         // Custom logic before model call
 *         return $next($payload, $config);
 *     }
 *
 *     // afterModel() uses default from AbstractMiddleware (delegates to handlePipeable())
 * }
 * ```
 */
abstract class AbstractMiddleware implements Middleware
{
    use CanPipe;

    /**
     * Hook that runs before the prompt is processed.
     * Default implementation delegates to handlePipeable().
     * Override this method to provide before-prompt logic.
     *
     * @param mixed $payload The input to process
     * @param RuntimeConfig $config The runtime context
     * @param Closure $next The next stage in the pipeline
     *
     * @return mixed The processed result
     */
    public function beforePrompt(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        return $this->handlePipeable($payload, $config, $next);
    }

    /**
     * Hook that runs before the model call.
     * Default implementation delegates to handlePipeable().
     * Override this method to provide before-model logic.
     *
     * @param mixed $payload The input to process
     * @param RuntimeConfig $config The runtime context
     * @param Closure $next The next stage in the pipeline
     *
     * @return mixed The processed result
     */
    public function beforeModel(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        return $this->handlePipeable($payload, $config, $next);
    }

    /**
     * Hook that runs after the model call.
     * Default implementation delegates to handlePipeable().
     * Override this method to provide after-model logic.
     *
     * @param mixed $payload The input to process
     * @param RuntimeConfig $config The runtime context
     * @param Closure $next The next stage in the pipeline
     *
     * @return mixed The processed result
     */
    public function afterModel(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        return $this->handlePipeable($payload, $config, $next);
    }

    /**
     * Handle the pipeline processing.
     * Default implementation passes through unchanged.
     * Override this method to provide default logic used by all hooks,
     * or override individual hook methods for hook-specific logic.
     *
     * @param mixed $payload The input to process
     * @param RuntimeConfig $config The runtime context
     * @param Closure $next The next stage in the pipeline
     *
     * @return mixed The processed result
     */
    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed
    {
        return $next($payload, $config);
    }
}

