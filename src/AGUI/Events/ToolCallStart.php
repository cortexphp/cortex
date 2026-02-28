<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use Cortex\AGUI\Enums\EventType;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final class ToolCallStart extends AbstractEvent implements Arrayable
{
    public EventType $type = EventType::ToolCallStart;

    public function __construct(
        public string $toolCallId = '',
        public string $toolCallName = '',
        public ?string $parentMessageId = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->buildArray([
            'toolCallId' => $this->toolCallId,
            'toolCallName' => $this->toolCallName,
            'parentMessageId' => $this->parentMessageId,
        ]);
    }
}
