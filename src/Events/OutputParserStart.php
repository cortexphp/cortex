<?php

declare(strict_types=1);

namespace Cortex\Events;

use Cortex\Contracts\OutputParser;

readonly class OutputParserStart
{
    public function __construct(
        public OutputParser $outputParser,
        public mixed $payload,
    ) {}
}
