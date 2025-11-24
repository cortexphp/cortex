<?php

declare(strict_types=1);

namespace Cortex\Events\Contracts;

use Cortex\Pipeline\RuntimeConfig;

interface RuntimeConfigEvent
{
    public RuntimeConfig $config { get; }
}
