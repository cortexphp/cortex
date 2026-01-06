<?php

declare(strict_types=1);

namespace Cortex\AGUI\Contracts;

use DateTimeImmutable;
use Cortex\AGUI\Enums\EventType;

interface Event
{
    /**
     * The type of the event.
     */
    public EventType $type { get; }

    /**
     * The timestamp of the event.
     */
    public ?DateTimeImmutable $timestamp { get; }

    /**
     * The raw event data.
     */
    public mixed $rawEvent { get; }

    /**
     * Set the timestamp for the event.
     */
    public function withTimestamp(DateTimeImmutable $timestamp): static;

    /**
     * Set the raw event for the event.
     */
    public function withRawEvent(mixed $rawEvent): static;

    /**
     * Convert the event to an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array;
}
