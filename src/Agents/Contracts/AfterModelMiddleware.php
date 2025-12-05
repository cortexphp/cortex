<?php

declare(strict_types=1);

namespace Cortex\Agents\Contracts;

use Closure;
use Cortex\Pipeline\RuntimeConfig;

/**
 * Middleware that runs after the LLM model call.
 */
interface AfterModelMiddleware extends Middleware
{
    /**
     * Hook that runs after the model call.
     *
     * @param mixed $payload The input to process
     * @param RuntimeConfig $config The runtime context
     * @param Closure $next The next stage in the pipeline
     *
     * @return mixed The processed result
     */
    public function afterModel(mixed $payload, RuntimeConfig $config, Closure $next): mixed;
}
