<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use DateTimeImmutable;
use Cortex\AGUI\Enums\EventType;

final class ReasoningMessageEnd extends AbstractEvent
{
    public function __construct(
        ?DateTimeImmutable $timestamp = null,
        mixed $rawEvent = null,
        public string $messageId = '',
    ) {
        parent::__construct($timestamp, $rawEvent);
        $this->type = EventType::ReasoningMessageEnd;
    }
}
