<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use DateTimeImmutable;
use Cortex\AGUI\Enums\EventType;

final class Raw extends AbstractEvent
{
    public function __construct(
        ?DateTimeImmutable $timestamp = null,
        mixed $rawEvent = null,
        public mixed $event = null,
        public ?string $source = null,
    ) {
        parent::__construct($timestamp, $rawEvent);
        $this->type = EventType::Raw;
    }
}
