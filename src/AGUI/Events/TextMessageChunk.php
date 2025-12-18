<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use DateTimeImmutable;
use Cortex\AGUI\Enums\EventType;

final class TextMessageChunk extends AbstractEvent
{
    public function __construct(
        ?DateTimeImmutable $timestamp = null,
        mixed $rawEvent = null,
        public ?string $messageId = null,
        public ?string $role = null,
        public ?string $delta = null,
    ) {
        parent::__construct($timestamp, $rawEvent);
        $this->type = EventType::TextMessageChunk;
    }
}
