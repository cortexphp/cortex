<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use DateTimeImmutable;
use Cortex\AGUI\Enums\EventType;

final class ReasoningStart extends AbstractEvent
{
    public function __construct(
        ?DateTimeImmutable $timestamp = null,
        mixed $rawEvent = null,
        public string $messageId = '',
        public ?string $encryptedContent = null,
    ) {
        parent::__construct($timestamp, $rawEvent);
        $this->type = EventType::ReasoningStart;
    }
}
