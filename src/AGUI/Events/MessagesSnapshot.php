<?php

declare(strict_types=1);

namespace Cortex\AGUI\Events;

use Cortex\AGUI\Enums\EventType;
use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final class MessagesSnapshot extends AbstractEvent implements Arrayable
{
    public EventType $type = EventType::MessagesSnapshot;

    /**
     * @param array<array-key, mixed> $messages
     */
    public function __construct(
        public array $messages = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->buildArray([
            'messages' => $this->messages,
        ]);
    }
}
