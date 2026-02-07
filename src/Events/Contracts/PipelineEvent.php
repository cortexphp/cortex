<?php

declare(strict_types=1);

namespace Cortex\Events\Contracts;

use Cortex\Pipeline;

interface PipelineEvent extends CortexEvent
{
    public Pipeline $pipeline { get; }
}
