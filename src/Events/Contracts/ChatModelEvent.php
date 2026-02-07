<?php

declare(strict_types=1);

namespace Cortex\Events\Contracts;

use Cortex\LLM\Contracts\LLM;

interface ChatModelEvent extends CortexEvent
{
    public LLM $llm { get; }
}
