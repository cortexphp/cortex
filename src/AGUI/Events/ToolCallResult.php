<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use Cortex\AGUI\Enums\EventType;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final class ToolCallResult extends AbstractEvent implements Arrayable
{
    public EventType $type = EventType::ToolCallResult;

    public function __construct(
        public string $messageId = '',
        public string $toolCallId = '',
        public string $content = '',
        public ?string $role = 'tool',
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->buildArray([
            'messageId' => $this->messageId,
            'toolCallId' => $this->toolCallId,
            'content' => $this->content,
            'role' => $this->role,
        ]);
    }
}
