<?php

declare(strict_types=1);

namespace Cortex\Agents\Contracts;

use Closure;
use Cortex\Pipeline\RuntimeConfig;

/**
 * Middleware that runs before the LLM model call.
 */
interface BeforeModelMiddleware extends Middleware
{
    /**
     * Hook that runs before the model call.
     *
     * @param mixed $payload The input to process
     * @param RuntimeConfig $config The runtime context
     * @param Closure $next The next stage in the pipeline
     *
     * @return mixed The processed result
     */
    public function beforeModel(mixed $payload, RuntimeConfig $config, Closure $next): mixed;
}
