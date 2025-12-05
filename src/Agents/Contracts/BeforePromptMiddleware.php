<?php

declare(strict_types=1);

namespace Cortex\Agents\Contracts;

use Closure;
use Cortex\Pipeline\RuntimeConfig;

/**
 * Middleware that runs before the prompt is processed.
 */
interface BeforePromptMiddleware extends Middleware
{
    /**
     * Hook that runs before the prompt is processed.
     *
     * @param mixed $payload The input to process
     * @param RuntimeConfig $config The runtime context
     * @param Closure $next The next stage in the pipeline
     *
     * @return mixed The processed result
     */
    public function beforePrompt(mixed $payload, RuntimeConfig $config, Closure $next): mixed;
}
