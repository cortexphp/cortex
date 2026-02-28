<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use Cortex\AGUI\Enums\EventType;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final class ToolCallArgs extends AbstractEvent implements Arrayable
{
    public EventType $type = EventType::ToolCallArgs;

    public function __construct(
        public string $toolCallId = '',
        public string $delta = '',
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->buildArray([
            'toolCallId' => $this->toolCallId,
            'delta' => $this->delta,
        ]);
    }
}
