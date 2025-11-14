<?php

declare(strict_types=1);

namespace Cortex\Events\Contracts;

use Closure;
use Cortex\Pipeline;
use Cortex\Contracts\Pipeable;

interface StageEvent
{
    public Pipeline $pipeline { get; }

    public Pipeable|Closure $stage { get; }
}
