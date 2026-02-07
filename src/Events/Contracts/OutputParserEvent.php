<?php

declare(strict_types=1);

namespace Cortex\Events\Contracts;

use Cortex\Contracts\OutputParser;

interface OutputParserEvent extends CortexEvent
{
    public OutputParser $outputParser { get; }
}
