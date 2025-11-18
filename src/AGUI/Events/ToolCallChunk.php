<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use DateTimeImmutable;
use Cortex\AGUI\Enums\EventType;

final class ToolCallChunk extends AbstractEvent
{
    public function __construct(
        ?DateTimeImmutable $timestamp = null,
        mixed $rawEvent = null,
        public ?string $toolCallId = null,
        public ?string $toolCallName = null,
        public ?string $parentMessageId = null,
        public ?string $delta = null,
    ) {
        parent::__construct($timestamp, $rawEvent);
        $this->type = EventType::ToolCallChunk;
    }
}
