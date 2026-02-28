<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use Cortex\AGUI\Enums\EventType;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final class Raw extends AbstractEvent implements Arrayable
{
    public EventType $type = EventType::Raw;

    public function __construct(
        public mixed $event = null,
        public ?string $source = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->buildArray([
            'event' => $this->event,
            'source' => $this->source,
        ]);
    }
}
