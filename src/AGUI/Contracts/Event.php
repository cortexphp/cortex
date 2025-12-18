<?php

declare(strict_types=1);

namespace Cortex\AGUI\Contracts;

use DateTimeImmutable;
use Cortex\AGUI\Enums\EventType;

interface Event
{
    public EventType $type { get; }

    public ?DateTimeImmutable $timestamp { get; }

    public mixed $rawEvent { get; }
}
