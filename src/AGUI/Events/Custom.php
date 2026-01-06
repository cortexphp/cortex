<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use DateTimeImmutable;
use Cortex\AGUI\Enums\EventType;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final class Custom extends AbstractEvent implements Arrayable
{
    public EventType $type = EventType::Custom;

    public function __construct(
        public string $name = '',
        public mixed $value = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->buildArray([
            'name' => $this->name,
            'value' => $this->value,
        ]);
    }
}
