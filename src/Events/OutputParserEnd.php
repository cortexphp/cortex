<?php

declare(strict_types=1);

namespace Cortex\Events;

use Cortex\Contracts\OutputParser;
use Cortex\Events\Contracts\OutputParserEvent;

readonly class OutputParserEnd implements OutputParserEvent
{
    public function __construct(
        public OutputParser $outputParser,
        public mixed $parsed,
    ) {}

    public function eventId(): string
    {
        return 'output_parser.end';
    }

    public function toArray(): array
    {
        return [];
    }
}
