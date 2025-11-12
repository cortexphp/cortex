<?php

declare(strict_types=1);

namespace Cortex\Contracts;

use Closure;
use Cortex\Pipeline;
use Cortex\Pipeline\RuntimeConfig;

interface Pipeable
{
    /**
     * Handle the pipeline processing.
     *
     * @param mixed $payload The input to process
     * @param RuntimeConfig $config The runtime context containing settings
     * @param Closure $next The next stage in the pipeline
     *
     * @return mixed The processed result
     */
    public function handlePipeable(mixed $payload, RuntimeConfig $config, Closure $next): mixed;

    /**
     * Pipe the pipeable into another pipeable.
     */
    public function pipe(self|callable $pipeable): Pipeline;
}
