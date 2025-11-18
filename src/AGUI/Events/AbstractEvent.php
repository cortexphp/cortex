<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use DateTimeImmutable;
use Cortex\AGUI\Contracts\Event;
use Cortex\AGUI\Enums\EventType;

abstract class AbstractEvent implements Event
{
    public readonly EventType $type;

    public function __construct(
        public ?DateTimeImmutable $timestamp = null,
        public mixed $rawEvent = null,
    ) {}
}
