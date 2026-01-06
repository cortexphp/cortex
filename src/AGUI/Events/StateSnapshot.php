<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use Cortex\AGUI\Enums\EventType;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final class StateSnapshot extends AbstractEvent implements Arrayable
{
    public EventType $type = EventType::StateSnapshot;

    public function __construct(
        public mixed $snapshot = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->buildArray([
            'snapshot' => $this->snapshot,
        ]);
    }
}
