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

    public function eventId(): string
    {
        return 'output_parser.start';
    }

    public function toArray(): array
    {
        return [];
    }
}
