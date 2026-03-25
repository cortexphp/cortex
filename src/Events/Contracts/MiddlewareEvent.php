<?php

declare(strict_types=1);

namespace Cortex\Events\Contracts;

use Cortex\Pipeline\RuntimeConfig;
use Cortex\Agents\Contracts\Middleware;

interface MiddlewareEvent extends CortexEvent
{
    public Middleware $middleware { get; }

    public RuntimeConfig $config { get; }
}
