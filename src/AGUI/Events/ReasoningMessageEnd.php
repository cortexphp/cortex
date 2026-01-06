<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use Cortex\AGUI\Enums\EventType;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final class ReasoningMessageEnd extends AbstractEvent implements Arrayable
{
    public EventType $type = EventType::ReasoningMessageEnd;

    public function __construct(
        public string $messageId = '',
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->buildArray([
            'messageId' => $this->messageId,
        ]);
    }
}
