<?php

declare(strict_types=1);

namespace Cortex\Events\Contracts;

use Cortex\Pipeline\RuntimeConfig;

interface RuntimeConfigEvent extends CortexEvent
{
    public RuntimeConfig $config { get; }
}
