<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use DateTimeImmutable;
use Cortex\AGUI\Enums\EventType;

final class MessagesSnapshot extends AbstractEvent
{
    /**
     * @param array<array-key, mixed> $messages
     */
    public function __construct(
        ?DateTimeImmutable $timestamp = null,
        mixed $rawEvent = null,
        public array $messages = [],
    ) {
        parent::__construct($timestamp, $rawEvent);
        $this->type = EventType::MessagesSnapshot;
    }
}
