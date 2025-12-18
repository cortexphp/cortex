<?php

declare(strict_types=1);

namespace Cortex\Events;

use Cortex\Contracts\OutputParser;
use Cortex\Events\Contracts\OutputParserEvent;

readonly class OutputParserStart implements OutputParserEvent
{
    public function __construct(
        public OutputParser $outputParser,
        public mixed $payload,
    ) {}
}
