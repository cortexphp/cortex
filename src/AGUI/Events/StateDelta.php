<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use DateTimeImmutable;
use Cortex\AGUI\Enums\EventType;

final class StateDelta extends AbstractEvent
{
    /**
     * @param array<array-key, mixed> $delta
     */
    public function __construct(
        ?DateTimeImmutable $timestamp = null,
        mixed $rawEvent = null,
        public array $delta = [],
    ) {
        parent::__construct($timestamp, $rawEvent);
        $this->type = EventType::StateDelta;
    }
}
