<?php

declare(strict_types=1);

namespace Cortex\Events;

use Throwable;
use Cortex\Contracts\OutputParser;
use Cortex\Events\Contracts\OutputParserEvent;

readonly class OutputParserError implements OutputParserEvent
{
    public function __construct(
        public OutputParser $outputParser,
        public mixed $payload,
        public Throwable $exception,
    ) {}
}
