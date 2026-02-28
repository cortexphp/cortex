<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use Cortex\AGUI\Enums\EventType;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final class ToolCallEnd extends AbstractEvent implements Arrayable
{
    public EventType $type = EventType::ToolCallEnd;

    public function __construct(
        public string $toolCallId = '',
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->buildArray([
            'toolCallId' => $this->toolCallId,
        ]);
    }
}
