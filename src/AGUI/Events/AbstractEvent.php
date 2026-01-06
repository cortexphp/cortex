<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use DateTimeImmutable;
use DateTimeInterface;
use Cortex\AGUI\Contracts\Event;
use Cortex\AGUI\Enums\EventType;

abstract class AbstractEvent implements Event
{
    public protected(set) EventType $type;

    public protected(set) ?DateTimeImmutable $timestamp;

    public protected(set) mixed $rawEvent;

    public function withTimestamp(DateTimeImmutable $timestamp): static
    {
        $this->timestamp = $timestamp;

        return $this;
    }

    public function withRawEvent(mixed $rawEvent): static
    {
        $this->rawEvent = $rawEvent;

        return $this;
    }

    protected function formattedTimestamp(): ?string
    {
        return $this->timestamp?->format(DateTimeInterface::ATOM);
    }

    protected function buildArray(array $additional = []): array
    {
        $payload = [
            'type' => $this->type->value,
            ...$additional,
        ];

        if ($this->timestamp !== null) {
            $payload['timestamp'] = $this->formattedTimestamp();
        }

        return $payload;
    }
}
