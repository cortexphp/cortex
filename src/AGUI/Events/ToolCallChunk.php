<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use Cortex\AGUI\Enums\EventType;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final class ToolCallChunk extends AbstractEvent implements Arrayable
{
    public EventType $type = EventType::ToolCallChunk;

    public function __construct(
        public ?string $toolCallId = null,
        public ?string $toolCallName = null,
        public ?string $parentMessageId = null,
        public ?string $delta = null,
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
            'delta' => $this->delta,
        ]);
    }
}
