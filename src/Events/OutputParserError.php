<?php

declare(strict_types=1);

namespace Cortex\Events;

use Throwable;
use Cortex\Contracts\OutputParser;

readonly class OutputParserError
{
    public function __construct(
        public OutputParser $outputParser,
        public mixed $payload,
        public Throwable $exception,
    ) {}
}
