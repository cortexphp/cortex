<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use Cortex\AGUI\Enums\EventType;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final class StateDelta extends AbstractEvent implements Arrayable
{
    public EventType $type = EventType::StateDelta;

    /**
     * @param array<array-key, mixed> $delta
     */
    public function __construct(
        public array $delta = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->buildArray([
            'delta' => $this->delta,
        ]);
    }
}
