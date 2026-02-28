<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use Cortex\AGUI\Enums\EventType;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final class TextMessageContent extends AbstractEvent implements Arrayable
{
    public EventType $type = EventType::TextMessageContent;

    public function __construct(
        public string $messageId = '',
        public string $delta = '',
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->buildArray([
            'messageId' => $this->messageId,
            'delta' => $this->delta,
        ]);
    }
}
