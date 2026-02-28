<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use Cortex\AGUI\Enums\EventType;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final class TextMessageChunk extends AbstractEvent implements Arrayable
{
    public EventType $type = EventType::TextMessageChunk;

    public function __construct(
        public ?string $messageId = null,
        public ?string $role = null,
        public ?string $delta = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->buildArray([
            'messageId' => $this->messageId,
            'role' => $this->role,
            'delta' => $this->delta,
        ]);
    }
}
