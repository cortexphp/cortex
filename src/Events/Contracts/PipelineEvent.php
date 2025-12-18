<?php

declare(strict_types=1);

namespace Cortex\Events\Contracts;

use Cortex\Pipeline;

interface PipelineEvent
{
    public Pipeline $pipeline { get; }
}
